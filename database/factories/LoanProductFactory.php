<?php

namespace Database\Factories;

use App\Models\LoanProduct;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoanProduct>
 */
class LoanProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->words(3, true),
            'interest_rate' => $this->faker->randomFloat(2, 5, 20),
            'max_tenure_months' => $this->faker->numberBetween(6, 24),
            'max_amount' => $this->faker->optional()->randomFloat(2, 100000, 1000000),
            'is_active' => true,
        ];
    }
}
