<?php

namespace Database\Factories;

use App\Models\DeliveryZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DeliveryZone> */
class DeliveryZoneFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => 'Zone '.fake()->unique()->numberBetween(1, 999), 'min_miles' => 0, 'max_miles' => 5];
    }
}
