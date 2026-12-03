<?php

namespace Database\Factories;

use App\Models\PaymentVoucher;
use App\Models\SupplierPayable;
use App\Models\SupplierPaymentAllocation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SupplierPaymentAllocation>
 */
class SupplierPaymentAllocationFactory extends Factory
{
    protected $model = SupplierPaymentAllocation::class;

    public function definition(): array
    {
        return [
            'payment_voucher_id' => PaymentVoucher::factory(),
            'supplier_payable_id' => SupplierPayable::factory(),
            'amount' => number_format(fake()->randomFloat(4, 1, 1000), 4, '.', ''),
            'wht_amount' => '0.0000',
            'idempotency_key' => (string) Str::uuid(),
            'created_at' => now(),
        ];
    }
}
