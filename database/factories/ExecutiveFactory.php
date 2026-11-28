<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Executive;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Executive>
 */
final class ExecutiveFactory extends Factory
{
    protected $model = Executive::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'post' => fake()->randomElement([
                'President',
                'Vice President',
                'Secretary',
                'Financial Secretary',
                'Treasurer',
                'Public Relations Officer',
                'Auditor',
            ]),
            'term_start_date' => now()->subMonths(3)->toDateString(),
            'term_end_date' => now()->addYear()->toDateString(),
            'status' => Executive::STATUS_ACTIVE,
            'notes' => null,
        ];
    }

    public function finished(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Executive::STATUS_FINISHED,
            'term_start_date' => now()->subYears(2)->toDateString(),
            'term_end_date' => now()->subYear()->toDateString(),
        ]);
    }

    public function openEnded(): static
    {
        return $this->state(fn (array $attributes): array => [
            'term_end_date' => null,
        ]);
    }
}
