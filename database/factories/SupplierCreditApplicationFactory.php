<?php

namespace Database\Factories;

use App\Models\SupplierCredit;
use App\Models\SupplierCreditApplication;
use App\Models\SupplierPayable;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SupplierCreditApplication>
 */
class SupplierCreditApplicationFactory extends Factory
{
    protected $model = SupplierCreditApplication::class;

    public function definition(): array
    {
        return [
            'application_number' => 'CRDAPP-'.strtoupper(Str::random(10)),
            'supplier_credit_id' => SupplierCredit::factory(),
            'supplier_id' => fn (array $attributes): string => SupplierCredit::query()->whereKey($attributes['supplier_credit_id'])->sole()->supplier_id,
            'supplier_payable_id' => SupplierPayable::factory(),
            'amount' => '100.0000',
            'idempotency_key' => (string) Str::uuid(),
            'request_hash' => hash('sha256', fake()->unique()->text()),
            'created_by' => User::factory()->admin(),
            'created_at' => now(),
        ];
    }
}
