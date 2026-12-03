<?php

namespace App\Models;

use App\Accounting\JournalLine;
use Database\Factories\SupplierInvoicePayableFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $invoice_id
 * @property string $supplier_payable_id
 * @property string $matched_amount
 * @property string $allocated_amount
 * @property string $variance_amount
 * @property-read Invoice $invoice
 * @property-read SupplierPayable $supplierPayable
 */
class SupplierInvoicePayable extends Model
{
    /** @use HasFactory<SupplierInvoicePayableFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'invoice_id',
        'supplier_payable_id',
        'matched_amount',
        'allocated_amount',
        'variance_amount',
    ];

    protected $casts = [
        'matched_amount' => 'decimal:4',
        'allocated_amount' => 'decimal:4',
        'variance_amount' => 'decimal:4',
    ];

    public function matchedKobo(): int
    {
        return JournalLine::toKobo((string) $this->matched_amount);
    }

    public function allocatedKobo(): int
    {
        return JournalLine::toKobo((string) $this->allocated_amount);
    }

    public function varianceKobo(): int
    {
        return JournalLine::toKobo((string) $this->variance_amount);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<SupplierPayable, $this> */
    public function supplierPayable(): BelongsTo
    {
        return $this->belongsTo(SupplierPayable::class);
    }
}
