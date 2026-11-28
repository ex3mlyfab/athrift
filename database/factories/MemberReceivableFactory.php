<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MemberReceivable;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MemberReceivable>
 */
final class MemberReceivableFactory extends Factory
{
    protected $model = MemberReceivable::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $amount = fake()->randomFloat(2, 100, 10000);

        return [
            'user_id' => User::factory(),
            'type' => MemberReceivable::TYPE_CREDIT_SALE,
            'source_id' => null,
            'reference' => 'AR-'.strtoupper(Str::random(12)),
            'description' => 'Credit sale '.Str::upper(Str::random(6)),
            'amount' => $amount,
            'settled_amount' => 0,
            'status' => MemberReceivable::STATUS_OPEN,
            'idempotency_key' => 'factory.receivable.'.Str::uuid(),
            'issued_at' => now(),
            'settled_at' => null,
        ];
    }

    public function settled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'settled_amount' => $attributes['amount'],
            'status' => MemberReceivable::STATUS_SETTLED,
            'settled_at' => now(),
        ]);
    }
}
