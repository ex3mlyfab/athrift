<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $number = 'SUP-'.fake()->unique()->numerify('######');
        $amount = '100.0000';

        return [
            'reference' => 'BILL-'.strtoupper((string) Str::ulid()),
            'supplier_id' => Supplier::factory(),
            'supplier_invoice_number' => $number,
            'supplier_invoice_number_normalized' => Str::lower($number),
            'bill_type' => 'direct',
            'issue_date' => today(),
            'due_date' => today(),
            'payment_terms_days' => 0,
            'amount' => $amount,
            'subtotal' => $amount,
            'tax_total' => '0.0000',
            'nonrecoverable_tax_amount' => '0.0000',
            'freight_amount' => '0.0000',
            'landed_cost_total' => $amount,
            'matched_grn_amount' => '0.0000',
            'variance_amount' => '0.0000',
            'variance_status' => 'not_applicable',
            'purpose' => 'expense.admin',
            'currency' => 'NGN',
            'status' => 'draft',
            'prepared_by' => User::factory()->admin(),
        ];
    }

    public function stock(): static
    {
        return $this->state(fn (): array => [
            'bill_type' => 'stock',
            'purpose' => 'inventory',
            'variance_status' => 'pending',
        ]);
    }
}
