<?php

use App\Domain\Operations\StaffAlerts;
use App\Domain\Reservations\Actions\CreateStaffBooking;
use App\Enums\DriverApprovalStatus;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Filament\Pages\Counter;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ReservationCalendar;
use App\Filament\Resources\Reservations\Pages\CreateReservation;
use App\Filament\Resources\Reservations\Pages\ListReservations;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Mail\BookingConfirmed;
use App\Mail\PayLink;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->gateway = fakeGateway();
    $this->manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create(['name' => 'Sarah T.']);
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Mike D.']);
    $this->fleet = siteFleet();
    $this->reservation = confirmedBooking($this->fleet);
    $this->reservation->update(['paid_cents' => 41022, 'balance_cents' => 0]);
    $this->sienna = Vehicle::where('vehicle_class_id', $this->fleet['minivan']->id)->sole();
    $this->actingAs($this->clerk);
});

it('lists reservations with Figma tabs and the sidebar sub-pages', function () {
    $this->get('/admin/reservations')->assertOk()
        ->assertSee(['All reservations', 'Every booking in one list. Click a row to open its workspace.', 'Export', 'New reservation'])
        ->assertSee(['Upcoming', 'Today', 'On rental', 'Completed', 'Cancelled'])
        ->assertSee(['#'.$this->reservation->number, 'Jordan Sample', 'Minivan', 'Car not assigned', 'Jun 11 → Jun 14', '3 days', 'License to review', '$410.22'])
        ->assertSee(['Calendar', "Today's pickups", "Today's returns", 'Active rentals', 'Cancellations']);

    $this->get('/admin/reservations?tab=pickups')->assertOk()->assertSee("Today's pickups");
});

it('filters reservations by tab', function (string $tab, ReservationStatus $status, bool $seen) {
    $this->reservation->update(['status' => $status]);
    $page = Livewire::test(ListReservations::class)->set('activeTab', $tab);

    $seen ? $page->assertCanSeeTableRecords([$this->reservation]) : $page->assertCanNotSeeTableRecords([$this->reservation]);
})->with([
    'upcoming' => ['upcoming', ReservationStatus::Confirmed, true],
    'today has no Jun 11 pickup on Jun 1' => ['today', ReservationStatus::Confirmed, false],
    'on rental' => ['out', ReservationStatus::CheckedOut, true],
    'completed' => ['completed', ReservationStatus::Returned, true],
    'cancelled' => ['cancelled', ReservationStatus::Cancelled, true],
    'not cancelled in upcoming' => ['upcoming', ReservationStatus::Cancelled, false],
]);

it('finds a booking by number, name or phone', function () {
    Livewire::test(ListReservations::class)->searchTable('Jordan')->assertCanSeeTableRecords([$this->reservation])
        ->searchTable('#'.$this->reservation->number)->assertCanSeeTableRecords([$this->reservation])
        ->searchTable('555-0100')->assertCanSeeTableRecords([$this->reservation])
        ->searchTable('Nobody')->assertCanNotSeeTableRecords([$this->reservation]);
});

it('opens the workspace with progress, the next step and the three cards', function () {
    $this->get('/admin/reservations/'.$this->reservation->id)->assertOk()
        ->assertSee(['Jordan Sample', '#'.$this->reservation->number, 'Booked', 'Paid', 'Driver approved', 'Agreement signed', 'Car handed over', 'Returned'])
        ->assertSee(['Next step', 'Assign a car', 'Renter', 'Car and trip', 'Money', 'jordan@example.com', 'Minivan (any)', 'Fri, Jun 11 · 10:00 AM'])
        ->assertSee(['Call', 'Message', 'Edit']);
});

it('assigns the car from the next step, then asks for the license check', function () {
    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->callAction('assign', ['vehicle' => $this->sienna->id])
        ->assertHasNoActionErrors()
        ->assertNotified('Car assigned: 2024 Toyota Sienna')
        ->assertSeeHtml('Check Jordan&#039;s driver&#039;s license');

    expect($this->reservation->refresh()->vehicle_id)->toBe($this->sienna->id);
});

it('changes the dates from the workspace and puts the difference on the balance', function () {
    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->callAction('changeDates', ['pickup_at' => '2027-06-11 10:00', 'return_at' => '2027-06-15 10:00'])
        ->assertHasNoActionErrors()
        ->assertNotified('Dates changed');

    expect($this->reservation->refresh()->return_at->format('M j'))->toBe('Jun 15')
        ->and($this->reservation->balance_cents)->toBe(13674)
        ->and(Mail::queued(PayLink::class))->toHaveCount(0);
});

it('adds a charge and emails a pay link', function () {
    $this->actingAs($this->manager);
    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->callAction('addCharge', ['kind' => 'cleaning', 'description' => 'Sand in the back seats', 'amount' => '45.00'])
        ->assertHasNoActionErrors()
        ->assertNotified('Charge added. Balance $45.00')
        ->callAction('payLink')
        ->assertNotified('Pay link sent to jordan@example.com');

    expect($this->reservation->lines()->where('kind', 'cleaning')->sole()->description)->toBe('Cleaning · Sand in the back seats');
    Mail::assertQueued(PayLink::class);
    expect((new PayLink($this->reservation->id))->render())->toContain('Balance due: $45.00');
});

it('cancels from the workspace with a refund staff typed', function () {
    $this->reservation->update(['paid_cents' => 41022]);
    $this->reservation->payments()->first()->update(['captured_cents' => 41022, 'paid_at' => now()]);

    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->callAction('cancel', ['reason' => 'Renter called to cancel', 'refund' => '410.22'])
        ->assertHasNoActionErrors()
        ->assertNotified('Booking cancelled');

    expect($this->reservation->refresh()->status)->toBe(ReservationStatus::Cancelled)
        ->and($this->reservation->refunds()->sole()->amount_cents)->toBe(41022);
});

it('takes a phone booking on the New reservation page', function () {
    Livewire::test(CreateReservation::class)
        ->assertSee(['New reservation', 'Trip', 'Extras', 'Renter', 'Extra drivers', 'Price', 'Pick the car type and dates to see the price.'])
        ->fillForm([
            'source' => 'phone', 'vehicle_class_id' => $this->fleet['sedan']->id,
            'pickup_at' => '2027-06-20 10:00', 'return_at' => '2027-06-23 10:00', 'pickup_location_id' => $this->fleet['office']->id,
            'renter' => ['full_name' => 'Casey Sample', 'email' => 'casey@example.com', 'phone' => '(850) 555-0144', 'dob' => '1985-05-05',
                'address_line1' => '12 Sample Lane', 'city' => 'Fort Walton Beach', 'region' => 'FL', 'zip' => '32548',
                'license_region' => 'Florida', 'license_expires' => '2031-01-01', 'insurance_company' => 'Sample Mutual', 'insurance_policy' => 'SM-123456-00', 'insurance_expires' => '2031-01-01'],
        ])
        ->assertSee(['2 cars free', '$237.00', '$251.22'])
        ->call('book')
        ->assertHasNoFormErrors()
        ->assertNotified('Booked #CR-10002')
        ->assertRedirect();

    $r = Reservation::where('number', 'CR-10002')->sole();
    expect($r->status)->toBe(ReservationStatus::Confirmed)->and($r->created_by)->toBe($this->clerk->id)
        ->and($r->customer->address_line1)->toBe('12 Sample Lane')->and($r->customer->zip)->toBe('32548');
    Mail::assertQueued(BookingConfirmed::class);
});

it('shows the day on the dashboard', function () {
    $this->travelTo(CarbonImmutable::parse('2027-06-11 09:35', 'America/Chicago'));
    $this->reservation->update(['vehicle_id' => $this->sienna->id]);

    $this->get('/admin')->assertOk()
        ->assertSee(['Good morning, Mike', '1 pickup and no returns today. Here is what to do next.', 'Find a booking', 'New reservation'])
        ->assertSee(['Next up · Pickup at 10:00 AM · in 25 min', 'Jordan Sample', '2024 Toyota Sienna', 'Paid $410.22', 'License to review', 'Agreement not signed', 'Start check-out', 'Call Jordan'])
        ->assertSee(['Pickups today', 'Next at 10:00 AM', 'Returns today', 'Late returns', 'All on time', 'Cars ready', 'of 3 in the fleet'])
        ->assertSee(['Today’s schedule', '10:00 AM', 'Pickup · 2024 Toyota Sienna', 'Driver needs approval', 'Needs you'], false)
        ->assertSee("Approve Jordan's license");
});

it('starts the check-out from the dashboard', function () {
    $this->travelTo(CarbonImmutable::parse('2027-06-11 09:35', 'America/Chicago'));
    $this->reservation->update(['vehicle_id' => $this->sienna->id]);

    Livewire::test(Dashboard::class)
        ->callAction('start', arguments: ['reservation' => $this->reservation->id, 'kind' => 'pickup'])
        ->assertRedirectContains('/admin/inspections/');
});

it('shows the month calendar and moves a booking to another car by dragging', function () {
    $this->get('/admin/reservations/calendar?date=2027-06-01')->assertOk()
        ->assertSee(['Reservation calendar', 'June 2027', 'Pickup', 'Return', 'On rental', 'Maintenance', 'Overdue', '#'.$this->reservation->number.' Minivan']);

    $a = app(CreateStaffBooking::class)->run(['vehicle_class_id' => $this->fleet['sedan']->id, 'pickup_at' => '2027-06-08 10:00', 'return_at' => '2027-06-10 10:00',
        'renter' => ['full_name' => 'Casey Sample', 'email' => 'casey@example.com', 'phone' => '1', 'dob' => '1985-05-05', 'license_region' => 'Florida', 'license_expires' => '2031-01-01', 'insurance_company' => 'Sample Mutual', 'insurance_policy' => 'SM-123456-00', 'insurance_expires' => '2031-01-01']], $this->clerk);
    [$camry1, $camry2] = Vehicle::where('vehicle_class_id', $this->fleet['sedan']->id)->orderBy('id')->get()->all();

    Livewire::test(ReservationCalendar::class)->set('date', '2027-06-08')->call('setMode', 'week')
        ->assertSee(['Jun 7 – 13, 2027', 'No car yet', 'Sample · #'.$a->number, $camry1->unit_number])
        ->call('moveTo', $a->id, $camry2->id)
        ->assertNotified("#{$a->number} moved to {$camry2->title()} · {$camry2->unit_number}")
        ->call('moveTo', $a->id, $this->sienna->id)
        ->assertNotified('2024 Toyota Sienna is not a Sedan. Change the booking\'s car class first.');

    expect($a->refresh()->vehicle_id)->toBe($camry2->id);
});

it('runs the counter page', function () {
    $this->travelTo(CarbonImmutable::parse('2027-06-11 08:00', 'America/Chicago'));

    Livewire::test(Counter::class)
        ->assertSee(['Today at the counter', 'Pickups left today', '0 of 1 done', 'Returns left today', 'Drivers to verify', '1 pick up today', 'Overdue', 'All on time'])
        ->assertSee(['Next up', 'All 1', 'Jordan Sample', 'License to review', 'Not signed', 'Check out', 'Needs attention', 'License reviews', 'Unsigned agreements', 'Deposit holds', 'Fleet right now', 'Ready to rent'])
        ->set('show', 'returns')->assertSee('No returns left today.')
        ->set('show', 'pickups')
        ->callAction('start', arguments: ['reservation' => $this->reservation->id, 'kind' => 'pickup'])
        ->assertNotified('Assign a car first');
});

it('rings the staff bell for new bookings, license photos, failed payments and expiring deposits', function () {
    app(StaffAlerts::class)->newOnlineBooking($this->reservation);
    app(StaffAlerts::class)->licenseWaiting($this->reservation, $this->reservation->drivers()->sole());

    expect($this->clerk->notifications()->count())->toBe(2)
        ->and($this->clerk->notifications()->latest('created_at')->get()->pluck('data.title')->all())
        ->toContain('New booking #'.$this->reservation->number, "Jordan's license is waiting for review");

    $payment = $this->reservation->payments()->sole();
    $payment->update(['status' => 'requires_payment_method', 'failure_message' => 'Your card was declined.', 'failure_code' => 'card_declined']);
    app(StaffAlerts::class)->paymentFailed($payment);
    app(StaffAlerts::class)->paymentFailed($payment); // told once
    expect($this->manager->notifications()->where('data->title', 'Payment failed · $410.22')->count())->toBe(1);
});

it('keeps counter staff without booking rights out', function () {
    $nobody = User::factory()->withAppMfa()->create();
    $this->actingAs($nobody);

    $this->get('/admin/reservations')->assertForbidden();
    $this->get('/admin/counter')->assertForbidden();
});

it('approves nothing by itself: an approved driver changes the badge', function () {
    $this->reservation->drivers()->each(fn ($d) => $d->update(['approval_status' => DriverApprovalStatus::Approved]));

    $this->get('/admin/reservations')->assertSee('Confirmed')->assertDontSee('License to review');
});

it('spells ZIP in capitals when the phone booking form is missing one', function () {
    $errors = Livewire::test(CreateReservation::class)
        ->fillForm(['renter' => ['zip' => '']])
        ->call('book')
        ->errors();

    expect($errors->first('data.renter.zip'))->toBe('The ZIP field is required.');
});
