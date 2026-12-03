<?php

namespace Database\Factories;

use App\Enums\PaymentVoucherStatus;
use App\Models\Account;
use App\Models\PaymentVoucher;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PaymentVoucher>
 */
class PaymentVoucherFactory extends Factory
{
    protected $model = PaymentVoucher::class;

    public function definition(): array
    {
        return [
            'voucher_number' => 'PV-'.strtoupper(Str::random(10)),
            'supplier_id' => Supplier::factory(),
            'account_id' => Account::factory()->state([
                'type' => 'asset',
                'normal_balance' => 'debit',
                'is_active' => true,
                'is_postable' => true,
            ]),
            'amount' => number_format(fake()->randomFloat(4, 1, 10000), 4, '.', ''),
            'net_total' => fn (array $attributes): string => (string) $attributes['amount'],
            'currency' => 'NGN',
            'description' => fake()->sentence(),
            'status' => PaymentVoucherStatus::Paid->value,
            'prepared_by' => User::factory()->admin(),
            'paid_at' => now(),
        ];
    }
}
