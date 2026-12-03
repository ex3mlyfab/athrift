<?php

namespace Database\Factories;

use App\Models\SupplierAdvance;
use App\Models\SupplierAdvanceApplication;
use App\Models\SupplierPayable;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SupplierAdvanceApplication>
 */
class SupplierAdvanceApplicationFactory extends Factory
{
    protected $model = SupplierAdvanceApplication::class;

    public function definition(): array
    {
        return [
            'application_number' => 'ADVAPP-'.strtoupper(Str::random(10)),
            'supplier_advance_id' => SupplierAdvance::factory(),
            'supplier_payable_id' => SupplierPayable::factory(),
            'amount' => '100.0000',
            'idempotency_key' => (string) Str::uuid(),
            'request_hash' => hash('sha256', fake()->unique()->text()),
            'created_by' => User::factory()->admin(),
            'created_at' => now(),
        ];
    }
}
