<?php

use App\Domain\Settings\Actions\ApproveRule;
use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Enums\StaffRole;
use App\Filament\Resources\VehicleClasses\Pages\CreateVehicleClass;
use App\Filament\Resources\VehicleClasses\Pages\EditVehicleClass;
use App\Filament\Resources\VehicleClasses\Pages\ListVehicleClasses;
use App\Filament\Resources\VehicleClasses\VehicleClassResource;
use App\Models\User;
use App\Models\VehicleClass;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    $this->owner = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create();
    $this->manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create();
    $this->counter = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create();
});

it('lets counter staff see vehicle types but not change them', function () {
    $class = VehicleClass::factory()->create();

    $this->actingAs($this->counter)->get(VehicleClassResource::getUrl())->assertOk();
    $this->actingAs($this->counter)->get(VehicleClassResource::getUrl('create'))->assertForbidden();
    $this->actingAs($this->counter)->get(VehicleClassResource::getUrl('edit', ['record' => $class]))->assertForbidden();
    $this->actingAs($this->manager)->get(VehicleClassResource::getUrl('create'))->assertOk();
});

it('creates a vehicle type with prices typed in dollars and stored in cents', function () {
    $this->actingAs($this->manager);

    Livewire::test(CreateVehicleClass::class)
        ->fillForm([
            'name' => 'Minivan', 'slug' => 'minivan', 'seats' => 8, 'bags' => 4, 'doors' => 4,
            'daily_rate_cents' => '129.00', 'weekly_rate_cents' => '', 'deposit_cents' => '250',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $class = VehicleClass::where('slug', 'minivan')->firstOrFail();
    expect($class->daily_rate_cents)->toBe(12900)
        ->and($class->weekly_rate_cents)->toBeNull()
        ->and($class->deposit_cents)->toBe(25000)
        ->and($class->weeklyRateCents())->toBe(7 * 12900);
});

it('leaves the deposit empty until the owner decides (Policy 8)', function () {
    $this->actingAs($this->manager);

    Livewire::test(CreateVehicleClass::class)
        ->fillForm(['name' => 'Sedan', 'slug' => 'sedan', 'seats' => 5, 'bags' => 2, 'doors' => 4, 'daily_rate_cents' => '79'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(VehicleClass::where('slug', 'sedan')->value('deposit_cents'))->toBeNull();

    Livewire::test(ListVehicleClasses::class)->assertSee('Needs client approval');
});

it('cannot approve deposits until every active type has one', function () {
    VehicleClass::factory()->create(['deposit_cents' => 25000]);
    VehicleClass::factory()->create(['deposit_cents' => null]);

    expect(fn () => app(ApproveRule::class)->run($this->owner, 8))->toThrow(ValidationException::class);
    expect(app(Policy::class)->isRuleApproved(8))->toBeFalse();
});

it('approves deposits from the vehicle types screen and keeps a snapshot', function () {
    VehicleClass::factory()->create(['slug' => 'suv', 'deposit_cents' => 30000]);
    VehicleClass::factory()->create(['slug' => 'old', 'deposit_cents' => null, 'is_active' => false]);
    $this->actingAs($this->owner);

    Livewire::test(ListVehicleClasses::class)->callAction('approveDeposits')->assertNotified();

    expect(app(Policy::class)->isRuleApproved(8))->toBeTrue()
        ->and(app(Policy::class)->value('money.deposit_amounts'))->toBe(['suv' => 30000]);
});

it('shows the approve button to the owner only', function () {
    $this->actingAs($this->manager);
    Livewire::test(ListVehicleClasses::class)->assertActionHidden('approveDeposits');
});

it('sends deposits back for approval when one changes', function () {
    $class = VehicleClass::factory()->create(['deposit_cents' => 30000]);
    app(ApproveRule::class)->run($this->owner, 8);
    $this->actingAs($this->manager);

    Livewire::test(EditVehicleClass::class, ['record' => $class->getRouteKey()])
        ->fillForm(['deposit_cents' => '350'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Policy::class)->ruleStatus(8))->toBe(SettingStatus::NeedsClientApproval);
});

it('does not reset the approval when only the name changes', function () {
    $class = VehicleClass::factory()->create(['deposit_cents' => 30000]);
    app(ApproveRule::class)->run($this->owner, 8);

    $class->update(['name' => 'Big SUV']);

    expect(app(Policy::class)->isRuleApproved(8))->toBeTrue();
});
