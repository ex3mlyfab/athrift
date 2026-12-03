<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\InvoiceAttachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<InvoiceAttachment>
 */
class InvoiceAttachmentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'uploaded_by' => User::factory()->admin(),
            'disk' => 'local',
            'path' => 'supplier-invoices/'.(string) Str::ulid().'.pdf',
            'original_name' => 'supplier-invoice.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1024,
            'sha256' => hash('sha256', (string) Str::random(32)),
        ];
    }
}
