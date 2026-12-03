<?php

namespace Database\Factories;

use App\Models\PaymentVoucher;
use App\Models\SupplierPaymentAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SupplierPaymentAttempt>
 */
class SupplierPaymentAttemptFactory extends Factory
{
    protected $model = SupplierPaymentAttempt::class;

    public function definition(): array
    {
        return [
            'payment_voucher_id' => PaymentVoucher::factory(),
            'attempt_type' => 'confirm',
            'attempt_number' => 1,
            'idempotency_key' => (string) Str::uuid(),
            'request_hash' => hash('sha256', (string) Str::uuid()),
            'status' => 'failed',
            'failure_reason' => fake()->sentence(),
            'created_by' => User::factory()->admin(),
            'created_at' => now(),
        ];
    }

    public function successful(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'successful',
            'failure_reason' => null,
        ]);
    }
}
