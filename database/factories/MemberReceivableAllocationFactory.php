<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MemberReceivable;
use App\Models\MemberReceivableAllocation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MemberReceivableAllocation>
 */
final class MemberReceivableAllocationFactory extends Factory
{
    protected $model = MemberReceivableAllocation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'member_receivable_id' => MemberReceivable::factory(),
            'type' => MemberReceivableAllocation::TYPE_SETTLEMENT,
            'source_id' => 'factory.allocation.'.Str::uuid(),
            'amount' => fake()->randomFloat(2, 100, 10000),
            'idempotency_key' => 'factory.receivable.allocation.'.Str::uuid(),
        ];
    }
}
