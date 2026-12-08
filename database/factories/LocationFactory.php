<?php

namespace Database\Factories;

use App\Enums\LocationFeeType;
use App\Enums\LocationType;
use App\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Location> */
class LocationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => LocationType::Hotel,
            'name' => fake()->company().' Resort',
            'city' => 'Fort Walton Beach',
            'zip' => '32548',
            'fee_type' => LocationFeeType::Zone,
        ];
    }
}
