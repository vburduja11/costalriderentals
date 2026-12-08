<?php

use App\Domain\Manage\Actions\CancelBooking;
use App\Domain\Operations\StaffAlerts;
use App\Enums\DepositStatus;
use App\Enums\InspectionType;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Filament\Pages\ReservationCalendar;
use App\Filament\Resources\Agreements\AgreementResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Inspections\InspectionResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Mail\AgreementCopy;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Money;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/*
 * Every place the admin shows a booking leads back to its workspace (spec I4: the reservation
 * workspace is the hub). A staff member can go from a booking number to everything about it.
 */

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->owner = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create(['name' => 'Olivia O.']);
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Mike D.']);
    $this->reservation = readyForPickup(siteFleet(), $this->clerk);
    $this->travelTo($this->reservation->pickup_at->copy()->subHour());
    $this->inspection = runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_200, 8);
    $this->reservation->refresh();
    $this->booking = ReservationResource::getUrl('view', ['record' => $this->reservation]);
});

it('links back to the booking from every admin page that shows it', function (string $who, Closure $page) {
    $this->actingAs($this->{$who});
    $url = $page($this->reservation);

    $this->get($url)->assertOk()->assertSee($this->booking, false);
})->with([
    'payments table' => ['owner', fn (Reservation $r) => PaymentResource::getUrl('index', ['tab' => 'all'])],
    'deposits on hold tab' => ['owner', fn (Reservation $r) => PaymentResource::getUrl('index', ['tab' => 'paid'])],
    'inspections table' => ['clerk', fn (Reservation $r) => InspectionResource::getUrl('index', ['tab' => 'all'])],
    'inspection page' => ['clerk', fn (Reservation $r) => InspectionResource::getUrl('view', ['record' => $r->inspections()->firstOrFail()])],
    'agreements table' => ['clerk', fn (Reservation $r) => AgreementResource::getUrl('index', ['tab' => 'all'])],
    'agreement page' => ['clerk', fn (Reservation $r) => AgreementResource::getUrl('view', ['record' => $r->currentAgreement()])],
    'customer page' => ['clerk', fn (Reservation $r) => CustomerResource::getUrl('view', ['record' => $r->customer])],
    'vehicle page' => ['clerk', fn (Reservation $r) => VehicleResource::getUrl('view', ['record' => $r->vehicle])],
    'calendar' => ['clerk', fn (Reservation $r) => ReservationCalendar::getUrl()],
]);

it('links today’s return on the dashboard to the booking', function () {
    $this->travelTo($this->reservation->return_at->copy()->subHour());

    $this->actingAs($this->clerk)->get('/admin')->assertOk()->assertSee($this->booking, false);
});

it('lists the car’s bookings, inspections and damage on the vehicle page', function () {
    $this->actingAs($this->clerk)->get(VehicleResource::getUrl('view', ['record' => $this->reservation->vehicle]))
        ->assertOk()
        ->assertDontSee('No upcoming bookings.')
        ->assertSee('#'.$this->reservation->number)
        ->assertSee(InspectionResource::getUrl('view', ['record' => $this->inspection]), false);
});

it('gives every staff notification a button to the booking', function () {
    $this->reservation->deposits()->create(['amount_cents' => 50000, 'status' => DepositStatus::Held, 'held_at' => now(), 'expires_at' => now()->addHours(10)]);
    $this->reservation->update(['status' => ReservationStatus::CheckedOut]);

    app(StaffAlerts::class)->depositsExpiring();

    $note = $this->owner->notifications()->latest()->firstOrFail();
    expect(collect($note->data['actions'])->pluck('url'))->toContain($this->booking);
});

it('gives the "decide the refund" notice after an online cancellation a button to the booking', function () {
    $this->reservation->update(['status' => ReservationStatus::Confirmed, 'pickup_at' => now()->addDays(5), 'return_at' => now()->addDays(8)]);
    $this->reservation->inspections()->delete();

    app(CancelBooking::class)->run($this->reservation->refresh(), 'Plans changed');

    $note = $this->owner->notifications()->latest()->firstOrFail();
    expect($note->data['title'])->toContain('decide the refund')
        ->and(collect($note->data['actions'])->pluck('url'))->toContain($this->booking);
});

it('lists the customer’s payments on the customer page, each linked to its booking', function () {
    $this->actingAs($this->clerk)->get(CustomerResource::getUrl('view', ['record' => $this->reservation->customer]))
        ->assertOk()
        ->assertSee(['Payments', '•••• 4242'])
        ->assertSee(Money::format($this->reservation->payments()->firstOrFail()->amount_cents))
        ->assertSee($this->booking, false);
});

it('links the office copy email to the booking, and keeps admin links out of the renter’s copy', function () {
    $agreement = $this->reservation->currentAgreement();

    expect((new AgreementCopy($agreement->id, office: true))->render())->toContain($this->booking)
        ->and((new AgreementCopy($agreement->id))->render())->not->toContain('/admin/');
});

it('opens Payments & deposits filtered to the booking, from the workspace link and the Refund action', function () {
    $this->actingAs($this->owner);
    $html = $this->get(ReservationResource::getUrl('view', ['record' => $this->reservation]))->assertOk()->getContent();
    $expected = PaymentResource::getUrl('index', ['tab' => 'all', 'search' => $this->reservation->number]);

    expect(html_entity_decode($html))->toContain($expected);
    Livewire\Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->assertActionHasUrl('refund', $expected);
});

it('offers the way back to the booking on a Payments list filtered to a booking with nothing in it yet', function () {
    $fresh = Reservation::factory()->create(['status' => ReservationStatus::Confirmed]);
    $url = PaymentResource::getUrl('index', ['tab' => 'all', 'search' => $fresh->number]);

    $this->actingAs($this->clerk)->get($url)->assertOk()
        ->assertDontSee('#'.$this->reservation->number) // only the searched booking's rows
        ->assertSee('Back to booking #'.$fresh->number)
        ->assertSee(ReservationResource::getUrl('view', ['record' => $fresh]), false);
});
