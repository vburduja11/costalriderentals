<?php

namespace Database\Factories;

use App\Enums\VehicleStatus;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vehicle> */
class VehicleFactory extends Factory
{
    public function definition(): array
    {
        [$make, $model] = fake()->randomElement([['Toyota', 'Sienna'], ['Toyota', 'Camry'], ['Chevrolet', 'Tahoe'], ['Jeep', 'Wrangler'], ['Ford', 'Mustang'], ['Nissan', 'Rogue']]);

        return [
            'vehicle_class_id' => VehicleClass::factory(),
            'unit_number' => 'CRR-'.fake()->unique()->numberBetween(100, 99999),
            // Fictional VIN: 17 characters, never I, O or Q.
            'vin' => fake()->unique()->regexify('[A-HJ-NPR-Z0-9]{17}'),
            'plate' => strtoupper(fake()->bothify('??? ###')),
            'plate_state' => 'FL',
            'year' => fake()->numberBetween(2021, 2025),
            'make' => $make,
            'model' => $model,
            'color' => fake()->randomElement(['White', 'Silver', 'Black', 'Blue', 'Red']),
            'seats' => 5,
            'odometer' => fake()->numberBetween(1000, 60000),
            'status' => VehicleStatus::Available,
        ];
    }
}
