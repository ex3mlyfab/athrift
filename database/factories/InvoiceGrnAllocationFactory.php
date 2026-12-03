<?php

namespace Database\Factories;

use App\Models\InvoiceGrnAllocation;
use App\Models\InvoiceItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceGrnAllocation>
 */
class InvoiceGrnAllocationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'invoice_item_id' => InvoiceItem::factory(),
            'allocated_quantity' => 1,
            'unit_cost' => '100.0000',
            'tax_rate' => '0.0000',
            'allocated_subtotal' => '100.0000',
            'allocated_tax' => '0.0000',
            'allocated_nonrecoverable_tax' => '0.0000',
            'allocated_freight' => '0.0000',
            'matched_amount' => '100.0000',
        ];
    }
}
