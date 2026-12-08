<?php

namespace Database\Factories;

use App\Enums\AddonUnitStatus;
use App\Models\Addon;
use App\Models\AddonUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AddonUnit> */
class AddonUnitFactory extends Factory
{
    public function definition(): array
    {
        return [
            'addon_id' => Addon::factory(),
            'label' => '#'.fake()->unique()->numberBetween(1, 99999),
            'status' => AddonUnitStatus::Available,
        ];
    }
}
