<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\SupplierInvoicePayable;
use App\Models\SupplierPayable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierInvoicePayable>
 */
class SupplierInvoicePayableFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'supplier_payable_id' => SupplierPayable::factory(),
            'matched_amount' => '100.0000',
            'allocated_amount' => '100.0000',
            'variance_amount' => '0.0000',
        ];
    }
}
