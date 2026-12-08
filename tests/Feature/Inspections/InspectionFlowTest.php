<?php

use App\Domain\Agreements\AgreementSnapshot;
use App\Domain\Booking\LineKind;
use App\Domain\Inspections\Actions\AddReturnCharges;
use App\Domain\Inspections\Actions\CompleteInspection;
use App\Domain\Inspections\Actions\RecordInspectionStep;
use App\Domain\Inspections\Actions\ScheduleInspection;
use App\Domain\Inspections\Actions\StartInspection;
use App\Domain\Inspections\InspectionChecklist;
use App\Domain\Inspections\InspectionPdf;
use App\Domain\Inspections\ReturnCharges;
use App\Enums\AgreementStatus;
use App\Enums\DocumentType;
use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Enums\PhotoAngle;
use App\Enums\ReservationStatus;
use App\Enums\SignatureRole;
use App\Enums\StaffRole;
use App\Enums\VehicleStatus;
use App\Models\Document;
use App\Models\InspectionItem;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Sarah T.']);
    $this->reservation = readyForPickup(siteFleet(), $this->clerk);
    $this->steps = app(RecordInspectionStep::class);
});

it('puts a pickup inspection on the to-do list when a booking is paid', function () {
    // RecordPayment is covered in BookingPaymentTest; here the schedule itself.
    $inspection = app(ScheduleInspection::class)->run($this->reservation, InspectionType::Pickup);

    expect($inspection->status)->toBe(InspectionStatus::ToDo)
        ->and($inspection->result()['label'])->toBe('To do');
});

it('needs a car on the booking and a paid booking before it starts', function () {
    $this->reservation->update(['vehicle_id' => null]);
    expect(fn () => app(StartInspection::class)->run($this->reservation, InspectionType::Pickup, $this->clerk))
        ->toThrow(ValidationException::class, 'Assign a car to this booking first.');

    $this->reservation->update(['vehicle_id' => Vehicle::first()->id, 'status' => ReservationStatus::PendingPayment]);
    expect(fn () => app(StartInspection::class)->run($this->reservation, InspectionType::Pickup, $this->clerk))
        ->toThrow(ValidationException::class, 'Only a paid, confirmed booking can be checked out.');

    expect(fn () => app(StartInspection::class)->run($this->reservation, InspectionType::Return, $this->clerk))
        ->toThrow(ValidationException::class);
});

it('seeds the paper page 3 lists: 15 checks and 14 condition areas', function () {
    app(StartInspection::class)->run($this->reservation, InspectionType::Pickup, $this->clerk);

    expect(InspectionItem::query()->checks()->count())->toBe(15)
        ->and(InspectionItem::query()->conditions()->count())->toBe(14);
});

it('asks for all 8 walk-around photos, keeps them private and replaces a retake', function () {
    $inspection = app(StartInspection::class)->run($this->reservation, InspectionType::Pickup, $this->clerk);

    foreach (array_slice(PhotoAngle::required(), 0, 6) as $angle) {
        $this->steps->addPhoto($inspection, $angle, carPhotoBytes());
    }
    expect(fn () => $this->steps->photosDone($inspection))->toThrow(ValidationException::class, 'Take the inside front photo next (6 of 8 done).');

    $this->steps->addPhoto($inspection, PhotoAngle::InsideFront, carPhotoBytes());
    $this->steps->addPhoto($inspection, PhotoAngle::InsideBack, carPhotoBytes());
    $this->steps->addPhoto($inspection, PhotoAngle::Front, carPhotoBytes('#123456')); // retake
    $this->steps->photosDone($inspection);

    $inspection->refresh();
    expect($inspection->photos)->toHaveCount(8)
        ->and($inspection->current_step)->toBe(2)
        ->and($inspection->odometer_photo_path)->toStartWith('inspections/');
    Storage::disk('local')->assertExists($inspection->photos->first()->path);
    expect(Storage::disk('local')->allFiles('inspections'))->toHaveCount(8);
    expect(Storage::disk('public')->allFiles('inspections'))->toBe([]);
});

it('takes miles and fuel, and refuses a reading lower than the car’s last', function () {
    $inspection = app(StartInspection::class)->run($this->reservation, InspectionType::Pickup, $this->clerk);

    expect(fn () => $this->steps->milesAndFuel($inspection, '', null))->toThrow(ValidationException::class);
    expect(fn () => $this->steps->milesAndFuel($inspection, 26_000, 8))->toThrow(ValidationException::class, 'That is lower than the last reading (27,100 miles).');

    $this->steps->milesAndFuel($inspection, '27845', 8);
    expect($inspection->refresh())->odometer->toBe(27_845)->fuel_eighths->toBe(8)->current_step->toBe(3);
});

it('marks everything OK with “Yes, all good”, or saves only what needs fixing', function () {
    $inspection = app(StartInspection::class)->run($this->reservation, InspectionType::Pickup, $this->clerk);

    expect(fn () => $this->steps->checks($inspection, false, []))->toThrow(ValidationException::class, 'Pick what needs fixing');

    $this->steps->checks($inspection, false, [
        'tire_tread_pressure' => ['result' => 'issue', 'remarks' => 'Front left low'],
        'upholstery_headliner' => ['result' => 'fair', 'remarks' => 'Small stain rear seat', 'cost_cents' => 4500],
    ]);
    $results = $inspection->results()->with('item')->get()->keyBy(fn ($r) => $r->item->key);
    expect($results)->toHaveCount(29)
        ->and($results['tire_tread_pressure']->result)->toBe('issue')
        ->and($results['engine_oil']->result)->toBe('ok')
        ->and($results['upholstery_headliner']->result)->toBe('fair')
        ->and($results['paint']->result)->toBe('good')
        ->and($inspection->refresh()->reconditioning_cents)->toBe(4500);

    $this->steps->checks($inspection, true);
    expect($inspection->results()->whereNotIn('result', ['ok', 'good'])->count())->toBe(0)
        ->and($inspection->refresh()->reconditioning_cents)->toBe(0)
        ->and($inspection->all_good)->toBeTrue();
});

it('finishes the pickup: both signatures, car out, return put on the list, PDF kept', function () {
    $inspection = runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_845, 8);

    expect($inspection->status)->toBe(InspectionStatus::Completed)
        ->and($inspection->signature(SignatureRole::Renter)->signer_name)->toBe('Jordan Sample')
        ->and($inspection->signature(SignatureRole::Renter)->consent_text)->toBe(CompleteInspection::CONSENT)
        ->and($inspection->signature(SignatureRole::Staff)->signer_name)->toBe('Sarah T.');

    $reservation = $this->reservation->refresh();
    expect($reservation->status)->toBe(ReservationStatus::CheckedOut)
        ->and($reservation->checked_out_at)->not->toBeNull()
        ->and($reservation->vehicle->status)->toBe(VehicleStatus::Rented)
        ->and($reservation->vehicle->odometer)->toBe(27_845)
        ->and($reservation->inspection(InspectionType::Return)->status)->toBe(InspectionStatus::ToDo);

    $doc = Document::where('type', DocumentType::InspectionPickup)->sole();
    expect($inspection->refresh()->document_id)->toBe($doc->id)->and($doc->documentable_id)->toBe($inspection->id);
    expect($inspection->update(['odometer' => 1]))->toBeTrue(); // the model itself is not locked…
    expect(fn () => $this->steps->milesAndFuel($inspection->refresh(), 30_000, 8))->toThrow(ValidationException::class, 'finished'); // …but the steps are
});

it('does not hand over the keys before the agreement is signed', function () {
    $this->reservation->currentAgreement()->update(['status' => AgreementStatus::ReadyToSign]);

    expect(fn () => runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_845, 8))
        ->toThrow(ValidationException::class, 'The rental agreement must be signed before the keys go out.');
    expect($this->reservation->refresh()->status)->toBe(ReservationStatus::Confirmed);
});

it('records pickup damage on the diagram with a close-up photo', function () {
    $inspection = runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_845, 8, function ($steps, $inspection) {
        $steps->addDamage($inspection, 'front', 72.5, 40, 'chip', 'Small chip on windshield', carPhotoBytes('#333333'));
        $steps->damageDone($inspection, true); // ignored: a mark was made
    });

    $damage = $inspection->damages->sole();
    expect($damage->is_new)->toBeFalse()
        ->and($damage->photos)->toHaveCount(1)
        ->and($inspection->no_new_damage)->toBeFalse();
});

it('compares the return with pickup and needs every angle checked', function () {
    runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_845, 8);
    $return = app(StartInspection::class)->run($this->reservation->refresh(), InspectionType::Return, $this->clerk);
    foreach (PhotoAngle::required() as $angle) {
        $this->steps->addPhoto($return, $angle, carPhotoBytes());
    }
    $this->steps->photosDone($return);
    expect(fn () => $this->steps->milesAndFuel($return, 27_000, 6))->toThrow(ValidationException::class, 'lower than the last reading (27,845 miles)');
    $this->steps->milesAndFuel($return, 28_545, 6);
    $this->steps->checks($return, true);

    $this->steps->compare($return, PhotoAngle::Front, 'new_damage');
    expect(fn () => $this->steps->damageDone($return, true))->toThrow(ValidationException::class, 'Compare the driver side photo with pickup first.');
    foreach (array_slice(PhotoAngle::required(), 1) as $angle) {
        $this->steps->compare($return, $angle, 'same');
    }
    expect(fn () => $this->steps->damageDone($return, true))->toThrow(ValidationException::class, 'tap the car where it is');

    $this->steps->addDamage($return, 'front', 50, 70, 'scratch', 'Bumper scratch');
    $this->steps->damageDone($return, true);
    $return = app(CompleteInspection::class)->run($return->refresh(), 'Jordan Sample', signaturePng(), $this->clerk);

    expect($return->newDamages())->toHaveCount(1)
        ->and($return->result()['label'])->toBe('New damage')
        ->and($this->reservation->refresh()->status)->toBe(ReservationStatus::Returned)
        ->and($this->reservation->vehicle->status)->toBe(VehicleStatus::Available)
        ->and($this->reservation->vehicle->odometer)->toBe(28_545);
});

it('works out return charges from the rules, and never invents a price', function () {
    runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_845, 8);
    $this->travelTo($this->reservation->return_at->copy()->addHours(3));
    $return = runInspection($this->reservation->refresh(), InspectionType::Return, $this->clerk, 28_545, 6);

    // Nothing set: no amounts, every line waits for the owner.
    $c = app(ReturnCharges::class)->for($return);
    expect($c['miles']['driven'])->toBe(700)
        ->and($c['miles']['allowed'])->toBeNull()
        ->and($c['fuel']['missing'])->toBe(2)
        ->and(collect($c['lines'])->pluck('amount_cents')->filter()->all())->toBe([])
        ->and($c['total_cents'])->toBe(0);

    setPolicy([
        'trip.miles_per_day' => 100, 'trip.overage_fee_per_mile' => 25,
        'trip.fuel_rule' => 'return_same_level', 'trip.refuel_fee_per_eighth' => 1000,
        'trip.late_grace_minutes' => 60, 'trip.late_fee' => 1500, 'trip.late_fee_per' => 'hour',
    ]);
    $days = $this->reservation->billable_days;
    $c = app(ReturnCharges::class)->for($return);
    $byKind = collect($c['lines'])->keyBy(fn ($l) => $l['kind']->value);
    expect($c['miles']['allowed'])->toBe(100 * $days)
        ->and($byKind['mileage']['amount_cents'])->toBe(max(0, 700 - 100 * $days) * 25)
        ->and($byKind['fuel']['amount_cents'])->toBe(2000)
        ->and($byKind['late_return']['amount_cents'])->toBe(2 * 1500)
        ->and($byKind['fuel']['status'])->toBe('approved');
});

it('adds the return charges to the bill once, and only for staff who take payments', function () {
    runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_845, 8);
    $return = runInspection($this->reservation->refresh(), InspectionType::Return, $this->clerk, 28_000, 4);
    setPolicy(['trip.fuel_rule' => 'return_full', 'trip.refuel_fee_per_eighth' => 1000]);
    $before = $this->reservation->refresh()->balance_cents;

    $added = app(AddReturnCharges::class)->run($return, $this->clerk);

    expect($added)->toBe(4000)
        ->and($this->reservation->refresh()->balance_cents)->toBe($before + 4000)
        ->and($this->reservation->lines()->where('kind', LineKind::Fuel)->sole()->description)->toBe('Refuel · 4/8 tank missing');
    expect(fn () => app(AddReturnCharges::class)->run($return->refresh(), $this->clerk))->toThrow(ValidationException::class, 'already added');
});

it('prints paper page 3 on the inspection PDF (items 37–43)', function () {
    $inspection = runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_845, 8, function ($steps, $inspection) {
        $steps->addDamage($inspection, 'left', 30, 50, 'dent', 'Rear door');
        $steps->damageDone($inspection, false);
    });
    $html = view('pdf.inspection', app(InspectionPdf::class)->viewData($inspection))->render();
    $vehicle = $inspection->vehicle;

    expect($html)
        // 37 initial vs termination, date, mileage
        ->toContain('Initial inspection (pickup)')->toContain('27,845')->toContain('Termination')
        // 38 year, make, model, color, body type, VIN (masked)
        ->toContain((string) $vehicle->year)->toContain($vehicle->make)->toContain($vehicle->model)->toContain($vehicle->color)->toContain('Body type')
        ->toContain(substr($vehicle->vin, -6))->not->toContain($vehicle->vin)
        // 40 damage diagram views
        ->toContain('Left side')->toContain('Right side')->toContain('Front')->toContain('Rear')->toContain('Dent · Rear door · Left')
        // 42 reconditioning total, 43 signatures
        ->toContain('Total reconditioning costs')->toContain('Customer signature')->toContain('Authorized dealer signature')->toContain('Sarah T.');
    // 39 the 15 checks, 41 the 14 condition areas with Good / Fair / Poor
    foreach ([...array_values(InspectionChecklist::CHECKS), ...array_values(InspectionChecklist::CONDITIONS)] as $label) {
        expect($html)->toContain(e($label));
    }

    $pdf = app(InspectionPdf::class)->render($inspection);
    expect($pdf)->toStartWith('%PDF');
});

it('fills odometer and fuel out on the agreement from the pickup inspection', function () {
    runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_845, 6);
    $data = app(AgreementSnapshot::class)->build($this->reservation->refresh());

    expect($data['mileage']['odometer_out'])->toBe('27,845')
        ->and($data['fuel']['out'])->toBe('¾');
});

it('puts the Coastal Ride logo at the top of the inspection PDF, like the other documents', function () {
    $inspection = runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_845, 8);
    $html = view('pdf.inspection', app(InspectionPdf::class)->viewData($inspection))->render();

    expect(str($html)->after('<div class="header">')->before('</div>')->toString())
        ->toContain('<img src="data:image/png;base64,');
});
