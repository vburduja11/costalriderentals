<?php

use App\Domain\Booking\Actions\PlaceHold;
use App\Domain\Booking\TripWindow;
use App\Domain\Settings\SettingStatus;
use App\Enums\AddonPricingModel;
use App\Enums\LocationFeeType;
use App\Enums\LocationType;
use App\Models\Addon;
use App\Models\AddonUnit;
use App\Models\Location;
use App\Models\ReservationHold;
use App\Models\Setting;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Models\ZipCode;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Feature and Browser tests boot Laravel and run against the MySQL test
| database (coastal_ride_testing), never SQLite: row locks, JSON columns and
| date maths must behave like production (spec I9).
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Browser');

pest()->extend(TestCase::class)->in('Unit');

// The two-process race test commits real rows, so it truncates instead of rolling back.
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Concurrency');

/**
 * Set policy values directly, as if the owner had decided them.
 *
 * @param  array<string, mixed>  $values  setting key => value (money in cents)
 */
function setPolicy(array $values, SettingStatus $status = SettingStatus::Approved): void
{
    foreach ($values as $key => $value) {
        Setting::where('key', $key)->firstOrFail()->update(['value' => $value, 'status' => $status]);
    }
}

/** Florida ZIP centres used by booking tests (from the Census file). */
function seedTestZips(): void
{
    foreach ([
        ['32548', 'Fort Walton Beach', 30.413213, -86.589259],
        ['32541', 'Destin', 30.395159, -86.478784],
        ['32566', 'Navarre', 30.425302, -86.892346],
        ['32580', 'Valparaiso', 30.506542, -86.51469],
        ['33101', 'Miami', 25.7743, -80.1937],
    ] as [$zip, $city, $lat, $lng]) {
        ZipCode::updateOrCreate(['zip' => $zip], ['city' => $city, 'latitude' => $lat, 'longitude' => $lng]);
    }
}

/**
 * A small fleet for the customer site: our office, 2 sedans and 1 minivan, one
 * tracked extra (2 booster seats). Time is fixed at Tue Jun 1 2027, 9:00 Central.
 *
 * @return array{office: Location, sedan: VehicleClass, minivan: VehicleClass, booster: Addon}
 */
function siteFleet(): array
{
    test()->seed(SettingsSeeder::class);
    test()->travelTo(CarbonImmutable::parse('2027-06-01 09:00', 'America/Chicago'));

    $office = Location::factory()->create([
        'type' => LocationType::Office, 'name' => 'Our office · 43 Beal Pkwy SE',
        'fee_type' => LocationFeeType::Free, 'zip' => '32548', 'sort' => 1,
    ]);
    $sedan = VehicleClass::factory()->create(['name' => 'Sedan', 'slug' => 'sedan', 'seats' => 5, 'bags' => 2, 'daily_rate_cents' => 7900, 'sort' => 1]);
    $minivan = VehicleClass::factory()->create(['name' => 'Minivan', 'slug' => 'minivan', 'seats' => 8, 'bags' => 4, 'daily_rate_cents' => 12900, 'sort' => 2]);
    Vehicle::factory()->count(2)->for($sedan, 'vehicleClass')->create(['make' => 'Toyota', 'model' => 'Camry', 'year' => 2024]);
    Vehicle::factory()->for($minivan, 'vehicleClass')->create(['make' => 'Toyota', 'model' => 'Sienna', 'year' => 2024]);

    $booster = Addon::factory()->create(['name' => 'Booster seat', 'slug' => 'booster-seat', 'icon' => 'child', 'tracks_units' => true, 'max_per_reservation' => 3, 'price_cents' => 900, 'pricing_model' => AddonPricingModel::PerDay]);
    AddonUnit::factory()->count(2)->for($booster)->create();

    return compact('office', 'sedan', 'minivan', 'booster');
}

/** A live hold the current test session owns (as if step 1 placed it). */
function ownedHold(VehicleClass $class, array $attributes = []): ReservationHold
{
    $hold = app(PlaceHold::class)->run(
        $class,
        TripWindow::fromLocal('2027-06-11 10:00', '2027-06-14 10:00'),
    );
    $hold->update($attributes);
    session(['booking.holds' => [$hold->public_id]]);

    return $hold->refresh();
}
