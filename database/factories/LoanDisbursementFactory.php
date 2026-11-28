<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Loan;
use App\Models\LoanDisbursement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LoanDisbursement>
 */
final class LoanDisbursementFactory extends Factory
{
    protected $model = LoanDisbursement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $gross = 12000.0;
        $interest = 1200.0;
        $fee = 0.0;

        return [
            'loan_id' => Loan::factory()->state(['loan_type' => 'cash', 'interest_upfront' => true]),
            'reference' => 'LD-'.Str::ulid(),
            'status' => LoanDisbursement::STATUS_PREPARED,
            'gross_amount' => $gross,
            'flat_interest' => $interest,
            'processing_fee' => $fee,
            'net_amount' => $gross - $interest - $fee,
            'bank_name' => fake()->randomElement(['Access Bank', 'GTBank', 'First Bank', 'Zenith Bank']),
            'account_name' => fake()->name(),
            'account_number' => fake()->numerify('##########'),
            'prepared_by_id' => User::factory()->admin(),
            'prepared_at' => now(),
            'completed_by_id' => null,
            'completed_at' => null,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => LoanDisbursement::STATUS_COMPLETED,
            'completed_by_id' => User::factory()->admin(),
            'completed_at' => now(),
        ]);
    }
}
