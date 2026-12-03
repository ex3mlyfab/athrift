<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Supplier;
use App\Models\SupplierCredit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SupplierCredit>
 */
class SupplierCreditFactory extends Factory
{
    protected $model = SupplierCredit::class;

    public function definition(): array
    {
        return [
            'credit_number' => 'CRD-'.strtoupper(Str::random(10)),
            'supplier_credit_number' => 'SC-'.fake()->unique()->numerify('########'),
            'supplier_id' => Supplier::factory(),
            'source_type' => Invoice::class,
            'source_id' => (string) Str::ulid(),
            'type' => 'price_credit',
            'credit_date' => today(),
            'amount' => '1000.0000',
            'currency' => 'NGN',
            'reason' => fake()->sentence(),
            'status' => 'draft',
            'idempotency_key' => (string) Str::uuid(),
            'request_hash' => hash('sha256', fake()->unique()->text()),
            'prepared_by' => User::factory()->admin(),
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (): array => ['status' => 'approved']);
    }
}
