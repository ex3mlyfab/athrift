<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceItem>
 */
class InvoiceItemFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'product_id' => Product::factory(),
            'line_number' => 1,
            'description' => fake()->sentence(),
            'quantity' => 1,
            'unit_cost' => '100.0000',
            'tax_rate' => '0.0000',
            'tax_recoverable' => true,
            'line_subtotal' => '100.0000',
            'tax_amount' => '0.0000',
            'nonrecoverable_tax_amount' => '0.0000',
            'freight_amount' => '0.0000',
            'landed_cost' => '100.0000',
            'total_amount' => '100.0000',
            'variance_amount' => '0.0000',
        ];
    }
}
