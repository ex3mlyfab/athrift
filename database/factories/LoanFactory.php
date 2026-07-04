<?php

namespace Database\Factories;

use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Loan>
 */
class LoanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'loan_product_id' => LoanProduct::factory(),
            'principal_amount' => $this->faker->randomFloat(2, 10000, 50000),
            'interest_rate' => 10,
            'tenure_months' => 12,
            'total_interest' => 5000,
            'total_payable' => 55000,
            'balance' => 55000,
            'status' => 'pending',
            'applied_at' => now(),
        ];
    }
}
