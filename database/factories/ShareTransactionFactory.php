<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ShareTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ShareTransaction>
 */
final class ShareTransactionFactory extends Factory
{
    protected $model = ShareTransaction::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 100);
        $unitPrice = 100.0;

        return [
            'user_id' => User::factory(),
            'type' => ShareTransaction::TYPE_PURCHASE,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'amount' => $quantity * $unitPrice,
            'reference' => 'SHT-'.strtoupper(Str::random(12)),
            'idempotency_key' => 'factory.share.'.Str::uuid(),
            'journal_entry_id' => null,
            'created_by_id' => null,
            'notes' => null,
        ];
    }

    public function refund(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => ShareTransaction::TYPE_REFUND,
            'quantity' => -abs((int) $attributes['quantity']),
        ]);
    }
}
