<?php

namespace Database\Factories;

use App\Models\SupplierCredit;
use App\Models\SupplierCreditTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SupplierCreditTransaction>
 */
class SupplierCreditTransactionFactory extends Factory
{
    protected $model = SupplierCreditTransaction::class;

    public function definition(): array
    {
        return [
            'supplier_credit_id' => SupplierCredit::factory(),
            'supplier_id' => fn (array $attributes): string => SupplierCredit::query()->whereKey($attributes['supplier_credit_id'])->sole()->supplier_id,
            'type' => 'approval',
            'direction' => 'debit',
            'amount' => '1000.0000',
            'balance_after' => '1000.0000',
            'idempotency_key' => 'supplier.credit.approval:'.Str::ulid(),
            'created_by' => User::factory()->admin(),
            'created_at' => now(),
        ];
    }
}
