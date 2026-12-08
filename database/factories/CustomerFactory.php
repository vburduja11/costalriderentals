<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Customer> Fictional people only. */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('(850) 555-####'),
            // Fictional: the renter's own insurance is required before signing and pickup.
            'insurance_company' => 'Sample Mutual',
            'insurance_policy_number' => fake()->numerify('SM-######-##'),
            'insurance_expires' => now()->addYear()->toDateString(),
        ];
    }
}
