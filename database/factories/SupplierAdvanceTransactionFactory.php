<?php

namespace Database\Factories;

use App\Models\Supplier;
use App\Models\SupplierAdvance;
use App\Models\SupplierAdvanceTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SupplierAdvanceTransaction>
 */
class SupplierAdvanceTransactionFactory extends Factory
{
    protected $model = SupplierAdvanceTransaction::class;

    public function definition(): array
    {
        return [
            'supplier_advance_id' => SupplierAdvance::factory(),
            'supplier_id' => Supplier::factory(),
            'type' => 'prepayment',
            'direction' => 'debit',
            'amount' => '1000.0000',
            'balance_after' => '1000.0000',
            'idempotency_key' => (string) Str::uuid(),
            'created_by' => User::factory()->admin(),
            'created_at' => now(),
        ];
    }
}
