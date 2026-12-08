<?php

namespace Database\Factories;

use App\Models\VehicleClass;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<VehicleClass> */
class VehicleClassFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->randomElement(['Sedan', 'SUV', 'Minivan', 'Convertible', 'Pickup', 'Compact', 'Full-size SUV', 'Jeep']);

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 99999),
            'seats' => fake()->numberBetween(4, 8),
            'bags' => fake()->numberBetween(1, 5),
            'doors' => 4,
            'daily_rate_cents' => fake()->numberBetween(59, 199) * 100,
            'deposit_cents' => null,
        ];
    }
}
