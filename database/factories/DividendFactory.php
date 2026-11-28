<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Dividend;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Dividend>
 */
final class DividendFactory extends Factory
{
    protected $model = Dividend::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'DIV-'.strtoupper(Str::random(12)),
            'financial_year' => (string) fake()->unique()->numberBetween(2000, 2100),
            'basis_date' => now()->toDateString(),
            'total_amount' => fake()->randomFloat(2, 1000, 100000),
            'total_shares' => fake()->numberBetween(100, 10000),
            'status' => Dividend::STATUS_DECLARED,
            'declared_by_id' => null,
            'journal_entry_id' => null,
            'notes' => null,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Dividend::STATUS_COMPLETED,
        ]);
    }
}
