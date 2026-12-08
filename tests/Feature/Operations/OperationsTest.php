<?php

use App\Domain\Agreements\Actions\PrepareAgreement;
use App\Domain\Delivery\Actions\UpdateDeliveryJob;
use App\Domain\Deposits\Actions\PlaceDepositHold;
use App\Domain\Inspections\Actions\ScheduleInspection;
use App\Domain\Operations\TodayBoard;
use App\Domain\Reservations\Actions\AssignVehicle;
use App\Domain\Reservations\Actions\CreateStaffBooking;
use App\Domain\Reservations\Actions\MarkNoShow;
use App\Domain\Reservations\ReservationProgress;
use App\Enums\AgreementStatus;
use App\Enums\DeliveryJobKind;
use App\Enums\DeliveryJobStatus;
use App\Enums\DepositStatus;
use App\Enums\DriverApprovalStatus;
use App\Enums\InspectionType;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Mail\BookingConfirmed;
use App\Models\DeliveryJob;
use App\Models\Reservation;
use App\Models\TaxRate;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->gateway = fakeGateway();
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Kim Clerk']);
    $this->fleet = siteFleet();
    TaxRate::create(['name' => 'Sample sales tax', 'rate_bps' => 600, 'applies_to' => null, 'is_active' => true]);
});

function phoneBooking(array $overrides = []): array
{
    return array_replace_recursive([
        'vehicle_class_id' => test()->fleet['sedan']->id,
        'pickup_at' => '2027-06-20 10:00', 'return_at' => '2027-06-23 10:00',
        'pickup_location_id' => test()->fleet['office']->id,
        'addons' => [],
        'renter' => ['full_name' => 'Casey Sample', 'email' => 'casey@example.com', 'phone' => '(850) 555-0144', 'dob' => '1985-05-05',
            'license_region' => 'Florida', 'license_expires' => '2031-01-01', 'insurance_company' => 'Sample Mutual', 'insurance_policy' => 'SM-123456-00', 'insurance_expires' => '2031-01-01'],
        'source' => 'phone',
    ], $overrides);
}

it('takes a phone booking with the same prices as the website and emails the renter a pay link', function () {

    $r = app(CreateStaffBooking::class)->run(phoneBooking(['notes' => 'Called from the hotel']), $this->clerk);

    expect($r->status)->toBe(ReservationStatus::Confirmed)
        ->and($r->source)->toBe(ReservationSource::Phone)
        ->and($r->created_by)->toBe($this->clerk->id)
        ->and($r->total_cents)->toBe(25122) // 3 × $79 + 6 %
        ->and($r->balance_cents)->toBe(25122)
        ->and($r->internal_notes)->toBe('Called from the hotel')
        ->and($r->customer->email)->toBe('casey@example.com')
        ->and($r->drivers()->sole()->approval_status)->toBe(DriverApprovalStatus::Pending)
        ->and($r->agreements()->count())->toBe(1)
        ->and($r->inspections()->count())->toBe(1)
        ->and($r->hold->released_at)->not->toBeNull();
    Mail::assertQueued(BookingConfirmed::class, fn (BookingConfirmed $m) => $m->paymentId === null);
    $mail = (new BookingConfirmed($r->id, null))->render();
    expect($mail)->toContain('Pay the balance online any time with')->toContain('Balance due before pickup');
});

it('will not phone-book a car that is not free, or with bad dates', function () {
    app(CreateStaffBooking::class)->run(phoneBooking(['vehicle_class_id' => $this->fleet['minivan']->id]), $this->clerk);

    expect(fn () => app(CreateStaffBooking::class)->run(phoneBooking(['vehicle_class_id' => $this->fleet['minivan']->id, 'renter' => ['email' => 'b@example.com']]), $this->clerk))
        ->toThrow(ValidationException::class, 'was just booked')
        ->and(fn () => app(CreateStaffBooking::class)->run(phoneBooking(['return_at' => '2027-06-19 10:00']), $this->clerk))
        ->toThrow(ValidationException::class, 'The return must be after the pickup.');
});

it('needs the manage bookings permission for staff actions', function () {
    $nobody = User::factory()->create();

    expect(fn () => app(CreateStaffBooking::class)->run(phoneBooking(), $nobody))->toThrow(AuthorizationException::class);
});

it('assigns only a free car of the booked class', function () {
    $first = confirmedBooking($this->fleet);
    app(ScheduleInspection::class)->run($first, InspectionType::Pickup);
    $sienna = Vehicle::where('vehicle_class_id', $this->fleet['minivan']->id)->sole();
    $camry = Vehicle::where('vehicle_class_id', $this->fleet['sedan']->id)->first();

    expect(app(AssignVehicle::class)->freeCars($first)->pluck('id')->all())->toBe([$sienna->id])
        ->and(fn () => app(AssignVehicle::class)->run($first, $camry, $this->clerk))->toThrow(ValidationException::class, 'is not a Minivan');

    app(AssignVehicle::class)->run($first, $sienna, $this->clerk);
    expect($first->refresh()->vehicle_id)->toBe($sienna->id)
        ->and($first->inspections()->sole()->vehicle_id)->toBe($sienna->id);

    // A second sedan booking can't take a car already given out for overlapping dates.
    $a = app(CreateStaffBooking::class)->run(phoneBooking(), $this->clerk);
    $b = app(CreateStaffBooking::class)->run(phoneBooking(['renter' => ['email' => 'other@example.com']]), $this->clerk);
    app(AssignVehicle::class)->run($a, $camry, $this->clerk);
    expect(fn () => app(AssignVehicle::class)->run($b, $camry, $this->clerk))->toThrow(ValidationException::class, 'is not free for these dates')
        ->and(app(AssignVehicle::class)->freeCars($b))->toHaveCount(1);
});

it('marks a no-show after the pickup time and releases the deposit', function () {
    $r = paidWithSavedCard(confirmedBooking($this->fleet));
    setPolicy(['money.deposit_timing' => 'at_booking']);
    app(PlaceDepositHold::class)->run($r);

    expect(fn () => app(MarkNoShow::class)->run($r, $this->clerk))->toThrow(ValidationException::class, 'The pickup time has not come yet.');

    $this->travelTo($r->pickup_at->copy()->addHours(3));
    app(MarkNoShow::class)->run($r, $this->clerk, 'No answer on the phone');

    expect($r->refresh()->status)->toBe(ReservationStatus::NoShow)
        ->and($r->cancellation_reason)->toBe('No-show. No answer on the phone')
        ->and($r->deposits()->sole()->status)->toBe(DepositStatus::Released)
        ->and($r->inspections()->count())->toBe(0)
        ->and(ReservationProgress::for($r)->nextStep()['title'])->toBe('Decide the refund');
});

it('keeps delivery and collection jobs in step with the booking', function () {
    $r = app(CreateStaffBooking::class)->run(phoneBooking(), $this->clerk);
    expect($r->deliveryJobs()->count())->toBe(0);

    $r->update(['pickup_address' => ['line1' => '1 Sample Resort Dr, Destin', 'zip' => '32541'], 'return_address' => ['line1' => '1 Sample Resort Dr, Destin', 'zip' => '32541']]);
    $jobs = $r->deliveryJobs()->orderBy('kind', 'desc')->get();
    expect($jobs->pluck('kind')->all())->toBe([DeliveryJobKind::Delivery, DeliveryJobKind::Collection])
        ->and($jobs[0]->scheduled_at->tz('America/Chicago')->format('M j g:i A'))->toBe('Jun 20 10:00 AM');

    $r->update(['pickup_at' => '2027-06-21 09:00']);
    expect($r->deliveryJobs()->where('kind', 'delivery')->sole()->scheduled_at->tz('America/Chicago')->format('M j g:i A'))->toBe('Jun 21 9:00 AM');

    $delivery = DeliveryJob::where('kind', 'delivery')->sole();
    app(UpdateDeliveryJob::class)->assign($delivery, $this->clerk, $this->clerk, 'Ring the front desk');
    expect($delivery->refresh()->assigned_to)->toBe($this->clerk->id)->and($delivery->notes)->toBe('Ring the front desk');

    $r->update(['status' => ReservationStatus::CheckedOut, 'checked_out_at' => now()]);
    expect($delivery->refresh()->status)->toBe(DeliveryJobStatus::Done)
        ->and(fn () => app(UpdateDeliveryJob::class)->complete($delivery, $this->clerk))->toThrow(ValidationException::class, 'already done');

    $r->update(['status' => ReservationStatus::Cancelled]);
    expect(DeliveryJob::where('kind', 'collection')->sole()->status)->toBe(DeliveryJobStatus::Cancelled)
        ->and($delivery->refresh()->status)->toBe(DeliveryJobStatus::Done);
});

it('walks the workspace through its next steps', function () {
    $r = confirmedBooking($this->fleet);
    $r->update(['paid_cents' => $r->total_cents, 'balance_cents' => 0]);
    app(PrepareAgreement::class)->run($r);
    $step = fn () => ReservationProgress::for($r->refresh())->nextStep();

    expect($step()['action'])->toBe('assign')
        ->and(collect(ReservationProgress::for($r)->steps())->pluck('state', 'label')->all())
        ->toBe(['Booked' => 'done', 'Paid' => 'done', 'Driver approved' => 'current', 'Agreement signed' => 'todo', 'Car handed over' => 'todo', 'Returned' => 'todo']);

    app(AssignVehicle::class)->run($r, Vehicle::where('vehicle_class_id', $r->vehicle_class_id)->sole(), $this->clerk);
    expect($step())->toMatchArray(['action' => 'driver', 'title' => 'Check Jordan\'s driver\'s license']);

    $r->drivers()->each(fn ($d) => $d->update(['approval_status' => DriverApprovalStatus::Approved]));
    $r->update(['balance_cents' => 5000]);
    expect($step())->toMatchArray(['action' => 'pay-link', 'title' => 'Balance $50.00 due']);

    $r->update(['balance_cents' => 0]);
    expect($step())->toMatchArray(['action' => 'sign', 'title' => 'Have Jordan sign the rental agreement']);

    $r->currentAgreement()->update(['status' => AgreementStatus::Signed, 'signed_at' => now()]);
    expect($step())->toMatchArray(['action' => 'check-out', 'title' => 'Ready for pickup']);

    $r->update(['status' => ReservationStatus::CheckedOut, 'checked_out_at' => now()]);
    expect($step()['action'])->toBe('check-in');
    $this->travelTo($r->return_at->copy()->addHours(2));
    expect($step()['title'])->toBe('Overdue: the car was due back 2 hours ago');
});

it('builds the dashboard day: next up, counts, schedule and what needs a person', function () {
    $this->travelTo(CarbonImmutable::parse('2027-06-11 08:00', 'America/Chicago'));
    $jordan = confirmedBooking($this->fleet); // Jun 11 10:00 pickup, minivan
    $out = app(CreateStaffBooking::class)->run(phoneBooking(['pickup_at' => '2027-06-11 08:30', 'return_at' => '2027-06-12 09:00']), $this->clerk);
    $late = Reservation::factory()->create([
        'customer_id' => $out->customer_id, 'vehicle_class_id' => $this->fleet['sedan']->id, 'status' => ReservationStatus::CheckedOut,
        'vehicle_id' => Vehicle::where('vehicle_class_id', $this->fleet['sedan']->id)->first()->id,
        'pickup_at' => '2027-06-08 09:00', 'return_at' => '2027-06-11 07:00', 'checked_out_at' => '2027-06-08 09:10',
    ]);
    $board = new TodayBoard;

    expect($board->nextUp()['reservation']->is($out))->toBeTrue()
        ->and($board->stats())->toMatchArray(['pickups' => 2, 'returns' => 1, 'late' => 1, 'lateText' => '2024 Toyota Camry · 1 hr late', 'fleet' => 3, 'ready' => 2])
        ->and($board->stats()['nextPickup']->format('g:i A'))->toBe('8:30 AM');

    $schedule = $board->schedule();
    expect($schedule->pluck('title')->all())->toBe(['Casey Sample', 'Casey Sample', 'Jordan Sample'])
        ->and($schedule[0]['badge'])->toBe(['label' => 'Late · 1 hr late', 'tone' => 'danger'])
        ->and($schedule[1]['badge']['label'])->toBe('Assign car')
        ->and($schedule[2]['subtitle'])->toBe('Pickup · Minivan');

    $needs = collect($board->needsYou(10));
    expect($needs->pluck('title')->all())->toContain('2024 Toyota Camry is 1 hr late', "Approve Jordan's license", "Approve Casey's license", '$176.96 still to pay');
});
