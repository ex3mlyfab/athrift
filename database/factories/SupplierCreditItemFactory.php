<?php

namespace Database\Factories;

use App\Models\SupplierCredit;
use App\Models\SupplierCreditItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierCreditItem>
 */
class SupplierCreditItemFactory extends Factory
{
    protected $model = SupplierCreditItem::class;

    public function definition(): array
    {
        return [
            'supplier_credit_id' => SupplierCredit::factory(),
            'description' => fake()->sentence(),
            'quantity' => 1,
            'unit_amount' => '100.0000',
            'subtotal' => '100.0000',
            'vat_amount' => '0.0000',
            'inventory_amount' => '0.0000',
            'variance_amount' => '100.0000',
            'amount' => '100.0000',
        ];
    }
}
