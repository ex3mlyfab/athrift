<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MemberFine;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MemberFine>
 */
final class MemberFineFactory extends Factory
{
    protected $model = MemberFine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'reference' => 'FIN-'.strtoupper(Str::random(12)),
            'amount' => fake()->randomFloat(2, 100, 10000),
            'reason' => fake()->sentence(4),
            'collected_via' => MemberFine::CHANNEL_CASH,
            'status' => MemberFine::STATUS_RECORDED,
            'journal_entry_id' => null,
            'savings_account_id' => null,
            'charged_by_id' => null,
        ];
    }

    public function viaSavings(): static
    {
        return $this->state(fn (array $attributes): array => [
            'collected_via' => MemberFine::CHANNEL_SAVINGS,
        ]);
    }
}
