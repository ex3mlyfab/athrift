<?php

namespace Database\Factories;

use App\Models\SupplierPayable;
use App\Models\SupplierPayableAdjustment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SupplierPayableAdjustment>
 */
class SupplierPayableAdjustmentFactory extends Factory
{
    protected $model = SupplierPayableAdjustment::class;

    public function definition(): array
    {
        return [
            'supplier_payable_id' => SupplierPayable::factory(),
            'type' => 'payment',
            'direction' => 'debit',
            'amount' => number_format(fake()->randomFloat(4, 1, 1000), 4, '.', ''),
            'idempotency_key' => (string) Str::uuid(),
            'created_by' => User::factory()->admin(),
            'created_at' => now(),
        ];
    }
}
