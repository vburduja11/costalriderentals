<?php

use App\Domain\Places\Distance;
use App\Domain\Settings\Actions\ApproveRule;
use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Enums\LocationFeeType;
use App\Enums\LocationType;
use App\Enums\StaffRole;
use App\Filament\Pages\Settings\DeliveryZones;
use App\Models\DeliveryZone;
use App\Models\Location;
use App\Models\User;
use App\Models\ZipCode;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    $this->owner = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create();
    $this->manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create();
    $this->counter = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create();
    ZipCode::insert([
        ['zip' => '32548', 'state' => 'FL', 'latitude' => 30.4058, 'longitude' => -86.6188],
        ['zip' => '32541', 'state' => 'FL', 'latitude' => 30.3935, 'longitude' => -86.4958],
    ]);
});

it('lets counter staff read delivery zones but not change them', function () {
    $this->actingAs($this->counter)->get(DeliveryZones::getUrl())->assertOk();

    Livewire::test(DeliveryZones::class)
        ->assertActionHidden('createZone')
        ->assertActionHidden('createLocation')
        ->assertActionHidden('save');
});

it('lists places and zones like Figma, with placeholders until prices are set', function () {
    Location::factory()->create(['name' => 'Our office · 43 Beal Pkwy SE', 'type' => LocationType::Office, 'fee_type' => LocationFeeType::Free]);
    Location::factory()->create(['name' => 'Destin–Fort Walton Beach Airport (VPS)', 'type' => LocationType::Airport, 'fee_type' => LocationFeeType::Flat, 'delivery_fee_cents' => null]);
    DeliveryZone::factory()->create(['name' => 'Zone 1', 'areas' => 'Fort Walton Beach, Okaloosa Island, Shalimar', 'min_miles' => 0, 'max_miles' => 5, 'delivery_fee_cents' => null]);
    $this->actingAs($this->manager);

    Livewire::test(DeliveryZones::class)
        ->assertSee(['Pickup & return places customers can choose', 'Our office · 43 Beal Pkwy SE', 'No charge', '$0.00'])
        ->assertSee(['Flat fee each way', 'Price to be confirmed'])
        ->assertSee(['Delivery zones (hotels and addresses)', 'Zone 1', '0–5 mi'])
        ->assertSee(['Zone map', 'Delivery rules']);
});

it('adds a zone with fees in cents and ZIP codes that must exist', function () {
    $this->actingAs($this->manager);

    Livewire::test(DeliveryZones::class)
        ->callAction('createZone', ['name' => 'Zone 1', 'min_miles' => 0, 'max_miles' => 5, 'delivery_fee_cents' => '25', 'collection_fee_cents' => '25', 'zips' => ['99999']])
        ->assertHasActionErrors(['zips']);

    Livewire::test(DeliveryZones::class)
        ->callAction('createZone', ['name' => 'Zone 1', 'min_miles' => 5, 'max_miles' => 2, 'delivery_fee_cents' => '25', 'collection_fee_cents' => '25'])
        ->assertHasActionErrors(['max_miles']);

    Livewire::test(DeliveryZones::class)
        ->callAction('createZone', ['name' => 'Zone 1', 'areas' => 'Shalimar', 'min_miles' => 0, 'max_miles' => 5, 'delivery_fee_cents' => '25', 'collection_fee_cents' => '30.50', 'zips' => ['32548']])
        ->assertHasNoActionErrors();

    $zone = DeliveryZone::firstOrFail();
    expect($zone->delivery_fee_cents)->toBe(2500)
        ->and($zone->collection_fee_cents)->toBe(3050)
        ->and($zone->zips->pluck('zip')->all())->toBe(['32548']);
});

it('does not put one ZIP in two zones', function () {
    DeliveryZone::factory()->create(['name' => 'Zone 1'])->zips()->create(['zip' => '32548']);
    $this->actingAs($this->manager);

    Livewire::test(DeliveryZones::class)
        ->callAction('createZone', ['name' => 'Zone 2', 'min_miles' => 5, 'max_miles' => 15, 'zips' => ['32548']])
        ->assertHasActionErrors(['zips']);
});

it('edits a place', function () {
    $airport = Location::factory()->create(['type' => LocationType::Airport, 'fee_type' => LocationFeeType::Flat]);
    $this->actingAs($this->manager);

    Livewire::test(DeliveryZones::class)
        ->callAction('editLocation', ['delivery_fee_cents' => '40', 'collection_fee_cents' => '40'], ['location' => $airport->id])
        ->assertHasNoActionErrors();

    expect($airport->fresh()->delivery_fee_cents)->toBe(4000);
});

it('saves the delivery rules as rule 26 settings, never with made-up values', function () {
    $this->actingAs($this->manager);

    Livewire::test(DeliveryZones::class)
        ->assertSchemaStateSet(['booking.delivery_notice_hours' => null])
        ->fillForm(['booking' => ['delivery_notice_hours' => 24, 'delivery_wait_minutes' => 15, 'delivery_after_hours_fee' => '35']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Policy::class)->value('booking.delivery_notice_hours'))->toBe(24)
        ->and(app(Policy::class)->value('booking.delivery_after_hours_fee'))->toBe(3500)
        ->and(app(Policy::class)->ruleStatus(26))->toBe(SettingStatus::NeedsClientApproval);
});

it('approves delivery prices only when every flat place and zone has fees', function () {
    Location::factory()->create(['type' => LocationType::Airport, 'fee_type' => LocationFeeType::Flat, 'delivery_fee_cents' => null]);
    expect(fn () => app(ApproveRule::class)->run($this->owner, 26))->toThrow(ValidationException::class);
});

it('measures straight-line miles between ZIP centres', function () {
    $miles = Distance::betweenZips('32548', '32541');

    expect($miles)->toBeGreaterThan(7)->toBeLessThan(8);
});
