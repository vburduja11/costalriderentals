<?php

namespace Database\Seeders;

use App\Enums\AddonUnitStatus;
use App\Enums\LocationFeeType;
use App\Enums\LocationType;
use App\Enums\VehicleCostType;
use App\Enums\VehicleStatus;
use App\Models\Addon;
use App\Models\DeliveryZone;
use App\Models\Location;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Models\ZipCode;
use App\Support\Images\WebpImage;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Fictional sample fleet, extras and places for local work and demos. Never run in
 * production. Policy values (deposits, extras prices, delivery fees, hours) stay
 * empty: they are the owner's to decide. Daily rates are sample numbers.
 *
 *   php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo seeder never runs in production.');
        }

        $this->places();
        $this->fleet();
        $this->extras();
    }

    private function places(): void
    {
        $office = ZipCode::find('32548');

        $places = [
            ['type' => LocationType::Office, 'name' => 'Our office · 43 Beal Pkwy SE', 'address_line1' => '43 Beal Pkwy SE', 'city' => 'Fort Walton Beach', 'zip' => '32548',
                'latitude' => $office?->latitude, 'longitude' => $office?->longitude, 'fee_type' => LocationFeeType::Free, 'delivery_fee_cents' => 0, 'collection_fee_cents' => 0, 'sort' => 1],
            ['type' => LocationType::Airport, 'name' => 'Destin–Fort Walton Beach Airport (VPS)', 'city' => 'Valparaiso', 'zip' => '32580', 'fee_type' => LocationFeeType::Flat,
                'instructions' => 'Curbside at departures', 'sort' => 2],
            ['type' => LocationType::Hotel, 'name' => 'Hotel or resort', 'fee_type' => LocationFeeType::Zone, 'sort' => 3],
            ['type' => LocationType::Address, 'name' => 'Any address (home, rental, office)', 'fee_type' => LocationFeeType::Zone, 'sort' => 4],
            ['type' => LocationType::QuoteOnly, 'name' => 'Other airports (ECP, PNS)', 'fee_type' => LocationFeeType::Quote, 'shown_online' => false, 'sort' => 5],
        ];
        foreach ($places as $p) {
            Location::firstOrCreate(['name' => $p['name']], $p);
        }

        $zones = [
            ['name' => 'Zone 1', 'areas' => 'Fort Walton Beach, Okaloosa Island, Shalimar', 'min_miles' => 0, 'max_miles' => 5, 'sort' => 1],
            ['name' => 'Zone 2', 'areas' => 'Destin, Mary Esther, Hurlburt Field area', 'min_miles' => 5, 'max_miles' => 15, 'sort' => 2],
            ['name' => 'Zone 3', 'areas' => 'Niceville, Navarre, Miramar Beach', 'min_miles' => 15, 'max_miles' => 25, 'sort' => 3],
            ['name' => 'Outside zones', 'areas' => 'Anywhere else in Florida', 'min_miles' => 25, 'max_miles' => null, 'quote_only' => true, 'sort' => 4],
        ];
        foreach ($zones as $z) {
            DeliveryZone::firstOrCreate(['name' => $z['name']], $z);
        }
    }

    private function fleet(): void
    {
        $types = [
            'sedan' => ['Sedan', 5, 2, 7900], 'suv' => ['SUV', 5, 3, 8900], 'minivan' => ['Minivan', 8, 4, 12900],
            'full-size-suv' => ['Full-size SUV', 8, 4, 16900], 'convertible' => ['Convertible', 4, 1, 14900], 'jeep' => ['Jeep', 4, 2, 13900],
        ];
        $sort = 0;
        foreach ($types as $slug => [$name, $seats, $bags, $rate]) {
            VehicleClass::firstOrCreate(['slug' => $slug], [
                'name' => $name, 'seats' => $seats, 'bags' => $bags, 'doors' => 4, 'daily_rate_cents' => $rate, 'sort' => ++$sort,
            ]);
        }

        // Fictional units; VINs are made up and do not decode to real cars.
        $cars = [
            ['CRR-201', 'minivan', 2024, 'Toyota', 'Sienna', 'Silver', 8, 'sienna', VehicleStatus::Available],
            ['CRR-202', 'sedan', 2023, 'Toyota', 'Camry', 'Silver', 5, 'camry', VehicleStatus::Available],
            ['CRR-203', 'full-size-suv', 2024, 'Chevrolet', 'Tahoe', 'Black', 8, 'tahoe', VehicleStatus::Available],
            ['CRR-204', 'jeep', 2023, 'Jeep', 'Wrangler', 'White', 4, 'wrangler', VehicleStatus::OutOfService],
            ['CRR-205', 'convertible', 2024, 'Ford', 'Mustang', 'Blue', 4, 'mustang', VehicleStatus::Available],
            ['CRR-206', 'suv', 2023, 'Nissan', 'Rogue', 'White', 5, 'rogue', VehicleStatus::Available],
            ['CRR-207', 'minivan', 2023, 'Toyota', 'Sienna', 'Silver', 8, 'sienna', VehicleStatus::Maintenance],
            ['CRR-208', 'sedan', 2024, 'Toyota', 'Camry', 'Silver', 5, 'camry', VehicleStatus::Available],
        ];

        foreach ($cars as $i => [$unit, $class, $year, $make, $model, $color, $seats, $photo, $status]) {
            $car = Vehicle::firstOrCreate(['unit_number' => $unit], [
                'vehicle_class_id' => VehicleClass::where('slug', $class)->value('id'), 'vin' => sprintf('1CRRDEMVEH%07d', $i + 1),
                'plate' => sprintf('CRR %03d', 101 + $i), 'year' => $year, 'make' => $make, 'model' => $model,
                'color' => $color, 'seats' => $seats, 'odometer' => 12000 + $i * 3150, 'status' => VehicleStatus::Available,
                'tank_gallons' => 18, 'acquired_on' => now()->subYears(1)->startOfYear(),
            ]);

            if ($car->wasRecentlyCreated) {
                $car->photos()->create([
                    'path' => WebpImage::store(database_path("seeders/demo/vehicles/{$photo}.jpg"), 'public', 'vehicles'),
                    'alt' => "{$year} {$make} {$model}", 'is_primary' => true,
                ]);
                $car->costs()->create(['type' => VehicleCostType::Service, 'amount_cents' => 8900, 'incurred_on' => now()->subWeeks(3 + $i),
                    'odometer' => $car->odometer - 400, 'notes' => 'Oil change and tire rotation', 'vendor' => 'Sample Auto Care']);
                if ($status === VehicleStatus::Maintenance) {
                    $car->update(['status' => $status]);
                    $car->blocks()->create(['starts_at' => now()->subDay(), 'reason' => 'Oil change']);
                } elseif ($status !== VehicleStatus::Available) {
                    $car->update(['status' => $status]);
                }
            }
        }
    }

    private function extras(): void
    {
        $extras = [
            ['Infant car seat', 'For babies up to 22 lb', 'child', 'coral', 6, 2],
            ['Booster seat', 'Ages 4 and up', 'child', 'gold', 8, 0],
            ['Beach umbrella', '7 ft, with sand anchor', 'umbrella', 'teal', 12, 0],
            ['Beach chairs (pair)', 'Low folding chairs', 'chair', 'indigo', 10, 0],
            ['Cooler', '48 quart, on wheels', 'cooler', 'red', 5, 0],
        ];

        foreach ($extras as $sort => [$name, $desc, $icon, $tone, $units, $damaged]) {
            $addon = Addon::firstOrCreate(['slug' => str($name)->slug()->value()], [
                'name' => $name, 'description' => $desc, 'icon' => $icon, 'tone' => $tone, 'sort' => $sort, 'max_per_reservation' => 2,
            ]);
            if ($addon->wasRecentlyCreated) {
                for ($n = 1; $n <= $units; $n++) {
                    $addon->units()->create([
                        'label' => "#{$n}",
                        'status' => $n <= $damaged ? AddonUnitStatus::Damaged : AddonUnitStatus::Available,
                        'expires_on' => $icon === 'child' ? now()->addYears(3)->startOfMonth() : null,
                    ]);
                }
            }
        }
    }
}
