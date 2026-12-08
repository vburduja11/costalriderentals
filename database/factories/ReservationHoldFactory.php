<?php

namespace Database\Factories;

use App\Models\ReservationHold;
use App\Models\VehicleClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReservationHold> */
class ReservationHoldFactory extends Factory
{
    public function definition(): array
    {
        $pickup = now()->addDays(5)->setTime(10, 0);

        return [
            'vehicle_class_id' => VehicleClass::factory(),
            'pickup_at' => $pickup,
            'return_at' => $pickup->copy()->addDays(3),
            'expires_at' => now()->addMinutes(15),
        ];
    }
}
