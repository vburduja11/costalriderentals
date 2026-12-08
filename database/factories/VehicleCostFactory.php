<?php

namespace Database\Factories;

use App\Enums\VehicleCostType;
use App\Models\Vehicle;
use App\Models\VehicleCost;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<VehicleCost> */
class VehicleCostFactory extends Factory
{
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'type' => VehicleCostType::Service,
            'amount_cents' => fake()->numberBetween(40, 400) * 100,
            'incurred_on' => fake()->dateTimeBetween('-6 months'),
            'notes' => 'Oil change',
        ];
    }
}
