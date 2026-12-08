<?php

use App\Domain\Agreements\AgreementSnapshot;
use App\Domain\Customers\RenterInsurance;
use App\Domain\Inspections\Actions\StartInspection;
use App\Enums\InspectionType;
use App\Enums\StaffRole;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Livewire\Booking\DriversStep;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create();
    $this->fleet = siteFleet();
});

it('requires the provider, policy number and an expiration through the return date when booking online', function () {
    $hold = ownedHold($this->fleet['sedan']);
    Livewire::test(DriversStep::class, ['hold' => $hold])
        ->assertSee(['Your car insurance', 'Insurance provider', 'Policy number', 'Policy expiration date'])
        ->call('save')
        ->assertHasErrors(['renter.insurance_company' => 'required', 'renter.insurance_policy' => 'required', 'renter.insurance_expires' => 'required'])
        ->set('renter.insurance_expires', $hold->return_at->subDays(2)->toDateString())->call('save')
        ->assertSee('The insurance policy must be valid through your return date.');
});

it('blocks pickup until the insurance is on file, and staff add it at the counter', function () {
    $r = readyForPickup($this->fleet, $this->clerk);
    $r->customer->update(['insurance_company' => null, 'insurance_policy_number' => null, 'insurance_expires' => null]);

    expect(fn () => app(StartInspection::class)->run($r->refresh(), InspectionType::Pickup, $this->clerk))
        ->toThrow(ValidationException::class, RenterInsurance::MISSING);

    $this->actingAs($this->clerk);
    Livewire::test(ViewReservation::class, ['record' => $r->id])
        ->assertSee(['Add renter’s insurance', RenterInsurance::MISSING])
        ->mountAction('insurance')->fillForm(['insurance_company' => 'Sample Mutual', 'insurance_policy' => 'SM-998877-01', 'insurance_expires' => $r->return_at->subDay()->toDateString()])
        ->callMountedAction()->assertNotified('The policy must be valid through the return date.')
        ->fillForm(['insurance_expires' => $r->return_at->addMonths(6)->toDateString()])
        ->callMountedAction()->assertHasNoActionErrors()
        ->assertNotified('Insurance saved');

    $data = app(AgreementSnapshot::class)->build($r->refresh(), 1);
    expect($data['insurance'])->toMatchArray(['company' => 'Sample Mutual', 'policy' => 'SM-998877-01'])
        ->and(RenterInsurance::problem($r))->toBeNull()
        ->and(json_encode(Activity::query()->latest('id')->first()?->properties))->not->toContain('998877');
});

it('blocks pickup when the policy ends before the return', function () {
    $r = readyForPickup($this->fleet, $this->clerk);
    $r->customer->update(['insurance_expires' => $r->return_at->subDays(3)->toDateString()]);

    expect(RenterInsurance::problem($r->refresh()))->toBe(RenterInsurance::EXPIRED);
});
