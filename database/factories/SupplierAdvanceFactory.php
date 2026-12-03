<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\Supplier;
use App\Models\SupplierAdvance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SupplierAdvance>
 */
class SupplierAdvanceFactory extends Factory
{
    protected $model = SupplierAdvance::class;

    public function definition(): array
    {
        return [
            'advance_number' => 'ADV-'.strtoupper(Str::random(10)),
            'supplier_id' => Supplier::factory(),
            'account_id' => Account::factory()->state(['type' => 'asset', 'is_active' => true, 'is_postable' => true]),
            'amount' => '1000.0000',
            'currency' => 'NGN',
            'payment_date' => today(),
            'description' => fake()->sentence(),
            'status' => 'draft',
            'idempotency_key' => (string) Str::uuid(),
            'request_hash' => hash('sha256', fake()->unique()->text()),
            'prepared_by' => User::factory()->admin(),
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (): array => ['status' => 'paid']);
    }
}
