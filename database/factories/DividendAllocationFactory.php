<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Dividend;
use App\Models\DividendAllocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DividendAllocation>
 */
final class DividendAllocationFactory extends Factory
{
    protected $model = DividendAllocation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'dividend_id' => Dividend::factory(),
            'user_id' => User::factory(),
            'shares_held' => fake()->numberBetween(1, 1000),
            'amount' => fake()->randomFloat(2, 10, 5000),
            'status' => DividendAllocation::STATUS_PENDING,
            'paid_at' => null,
            'journal_entry_id' => null,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => DividendAllocation::STATUS_PAID,
            'paid_at' => now(),
        ]);
    }
}
