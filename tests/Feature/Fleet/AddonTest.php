<?php

use App\Domain\Settings\Actions\ApproveRule;
use App\Domain\Settings\Actions\UpdateRule;
use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Enums\AddonPricingModel;
use App\Enums\AddonUnitStatus;
use App\Enums\StaffRole;
use App\Filament\Resources\Addons\AddonResource;
use App\Filament\Resources\Addons\Pages\CreateAddon;
use App\Filament\Resources\Addons\Pages\EditAddon;
use App\Filament\Resources\Addons\Pages\ListAddons;
use App\Filament\Resources\Addons\RelationManagers\UnitsRelationManager;
use App\Models\Addon;
use App\Models\AddonUnit;
use App\Models\Reservation;
use App\Models\User;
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

function addonWithUnits(array $attributes, int $available, int $other = 0): Addon
{
    $addon = Addon::factory()->create(['tracks_units' => true, ...$attributes]);
    AddonUnit::factory()->count($available)->for($addon)->create(['status' => AddonUnitStatus::Available]);
    AddonUnit::factory()->count($other)->for($addon)->create(['status' => AddonUnitStatus::Damaged]);

    return $addon;
}

it('shows each extra as a card with how many are free today', function () {
    addonWithUnits(['name' => 'Infant car seat', 'description' => 'For babies up to 22 lb', 'price_cents' => null], 4, 2);
    addonWithUnits(['name' => 'Beach chairs (pair)', 'price_cents' => 1000], 2, 8);
    addonWithUnits(['name' => 'Cooler'], 0, 5);
    $this->actingAs($this->counter);

    Livewire::test(ListAddons::class)
        ->assertSee(['Infant car seat', 'For babies up to 22 lb', '4 of 6 free today', 'Available'])
        ->assertSee(['2 of 10 free today', 'Running low'])
        ->assertSee(['0 of 5 free today', 'All out'])
        ->assertSee(['Price to be confirmed', '$10.00'])
        ->assertSee('Per day or per trip? The client still needs to choose how extras are charged.');
});

it('shows the additional driver card from rule 3', function () {
    $this->actingAs($this->manager);

    Livewire::test(ListAddons::class)
        ->assertSee(['Additional driver', 'Max drivers per booking', 'Needs client approval']);

    app(UpdateRule::class)->run($this->manager, 3, [
        'drivers.additional_driver_fee' => 1250, 'drivers.additional_driver_fee_per' => 'day', 'drivers.max_additional_drivers' => 2,
    ]);
    app(ApproveRule::class)->run($this->owner, 3);

    Livewire::test(ListAddons::class)->assertSee(['$12.50 per day', 'Up to 2']);
});

it('lets counter staff see extras but not add or edit them', function () {
    $addon = Addon::factory()->create();

    $this->actingAs($this->counter)->get(AddonResource::getUrl())->assertOk();
    $this->actingAs($this->counter)->get(AddonResource::getUrl('create'))->assertForbidden();
    $this->actingAs($this->counter)->get(AddonResource::getUrl('edit', ['record' => $addon]))->assertForbidden();
});

it('adds an extra with its price in dollars and a pricing model', function () {
    $this->actingAs($this->manager);

    Livewire::test(CreateAddon::class)
        ->fillForm([
            'name' => 'Beach umbrella', 'slug' => 'beach-umbrella', 'description' => '7 ft, with sand anchor',
            'pricing_model' => AddonPricingModel::PerTrip->value, 'price_cents' => '15', 'max_charge_cents' => '',
            'max_per_reservation' => 2, 'tracks_units' => true, 'icon' => 'umbrella', 'tone' => 'teal',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Addon::where('slug', 'beach-umbrella')->value('price_cents'))->toBe(1500);
});

it('manages each physical unit, with expiry dates for car seats', function () {
    $addon = Addon::factory()->create(['tracks_units' => true]);
    $this->actingAs($this->manager);

    Livewire::test(UnitsRelationManager::class, ['ownerRecord' => $addon, 'pageClass' => EditAddon::class])
        ->callTableAction('create', data: ['label' => 'Seat #3', 'serial' => 'GR-55', 'status' => 'available', 'expires_on' => '2030-01-31'])
        ->assertHasNoTableActionErrors();

    expect($addon->units()->first()?->expires_on?->toDateString())->toBe('2030-01-31');
});

it('does not count expired units as free', function () {
    $addon = addonWithUnits([], 2);
    AddonUnit::factory()->for($addon)->create(['status' => AddonUnitStatus::Available, 'expires_on' => now()->subDay()]);

    expect($addon->freeUnitsOn(now()))->toBe(2)->and($addon->countedUnits())->toBe(3);
});

it('only approves extras prices when every active extra has one (Policy 25)', function () {
    $priced = Addon::factory()->create(['slug' => 'cooler', 'price_cents' => 1500, 'pricing_model' => AddonPricingModel::PerTrip]);
    $unpriced = Addon::factory()->create(['price_cents' => null]);

    expect(fn () => app(ApproveRule::class)->run($this->owner, 25))->toThrow(ValidationException::class);

    $unpriced->update(['is_active' => false]);
    $this->actingAs($this->owner);
    Livewire::test(ListAddons::class)->callAction('approvePrices')->assertNotified();

    expect(app(Policy::class)->isRuleApproved(25))->toBeTrue()
        ->and(app(Policy::class)->value('booking.addon_prices'))->toBe(['cooler' => ['price_cents' => 1500, 'pricing_model' => 'per_trip', 'max_charge_cents' => null]]);

    $priced->update(['price_cents' => 2000]);
    expect(app(Policy::class)->ruleStatus(25))->toBe(SettingStatus::PriceToBeConfirmed);
});

it('takes extras booked for today out of the free count', function () {
    $seat = addonWithUnits(['name' => 'Infant car seat'], 4);
    $booking = Reservation::factory()->create(['pickup_at' => now()->subDay(), 'return_at' => now()->addDay()]);
    $booking->addons()->create(['addon_id' => $seat->id, 'quantity' => 1]);
    $this->actingAs($this->manager);

    Livewire::test(ListAddons::class)->assertSee('3 of 4 free today');
});
