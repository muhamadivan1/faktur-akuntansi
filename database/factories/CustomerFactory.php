<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => 'PT '.fake()->unique()->company(), 'email' => fake()->unique()->companyEmail(), 'payment_terms' => 30, 'is_active' => true];
    }
}
