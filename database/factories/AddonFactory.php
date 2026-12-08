<?php

namespace Database\Factories;

use App\Models\Addon;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Addon> */
class AddonFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->randomElement(['Infant car seat', 'Booster seat', 'Beach umbrella', 'Beach chairs (pair)', 'Cooler', 'Boogie board']);

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 99999),
            'description' => fake()->sentence(4),
            'pricing_model' => null,
            'price_cents' => null,
            'max_per_reservation' => 2,
            'tracks_units' => true,
        ];
    }
}
