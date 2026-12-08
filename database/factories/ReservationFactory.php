<?php

namespace Database\Factories;

use App\Enums\ReservationStatus;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\VehicleClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Reservation> */
class ReservationFactory extends Factory
{
    public function definition(): array
    {
        $pickup = now()->addDays(fake()->numberBetween(2, 30))->setTime(10, 0);

        return [
            'number' => 'CRR-'.fake()->unique()->numberBetween(10000, 99999),
            'customer_id' => Customer::factory(),
            'vehicle_class_id' => VehicleClass::factory(),
            'status' => ReservationStatus::Confirmed,
            'pickup_at' => $pickup,
            'return_at' => $pickup->copy()->addDays(3),
        ];
    }
}
