<?php

namespace Database\Factories;

use App\Models\SupplierPaymentAllocation;
use App\Models\SupplierWhtRemittance;
use App\Models\SupplierWhtRemittanceItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierWhtRemittanceItem>
 */
class SupplierWhtRemittanceItemFactory extends Factory
{
    protected $model = SupplierWhtRemittanceItem::class;

    public function definition(): array
    {
        return [
            'supplier_wht_remittance_id' => SupplierWhtRemittance::factory(),
            'supplier_payment_allocation_id' => SupplierPaymentAllocation::factory(),
            'amount' => number_format(fake()->randomFloat(4, 0.01, 1000), 4, '.', ''),
            'created_at' => now(),
        ];
    }
}
