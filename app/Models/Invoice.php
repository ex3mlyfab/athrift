<?php

namespace App\Models;

use App\Accounting\JournalLine;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $reference
 * @property string|null $supplier_invoice_number
 * @property string|null $supplier_invoice_number_normalized
 * @property string|null $bill_type
 * @property string|null $member_id
 * @property string|null $supplier_id
 * @property Carbon $issue_date
 * @property Carbon $due_date
 * @property string $amount
 * @property string $purpose
 * @property string $status
 * @property int|null $payment_terms_days
 * @property string $subtotal
 * @property string $tax_total
 * @property string $nonrecoverable_tax_amount
 * @property string $freight_amount
 * @property string $landed_cost_total
 * @property string $matched_grn_amount
 * @property string $variance_amount
 * @property string|null $variance_status
 * @property string|null $journal_entry_id
 * @property array<string, mixed>|null $supplier_snapshot
 * @property-read Collection<int, InvoiceItem> $items
 * @property-read Collection<int, InvoiceGrnAllocation> $grnAllocations
 * @property-read Collection<int, SupplierInvoicePayable> $payableAllocations
 * @property-read Collection<int, InvoiceAttachment> $attachments
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'reference',
        'idempotency_key',
        'request_hash',
        'member_id',
        'supplier_id',
        'supplier_invoice_number',
        'supplier_invoice_number_normalized',
        'bill_type',
        'issue_date',
        'due_date',
        'payment_terms_days',
        'amount',
        'subtotal',
        'tax_total',
        'nonrecoverable_tax_amount',
        'freight_amount',
        'landed_cost_total',
        'matched_grn_amount',
        'variance_amount',
        'variance_status',
        'purpose',
        'currency',
        'status',
        'notes',
        'journal_entry_id',
        'prepared_by',
        'submitted_by',
        'approved_by',
        'posted_by',
        'disputed_by',
        'cancelled_by',
        'variance_override_by',
        'submitted_at',
        'approved_at',
        'posted_at',
        'disputed_at',
        'cancelled_at',
        'dispute_reason',
        'cancellation_reason',
        'variance_override_reason',
        'supplier_snapshot',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'due_date' => 'date',
        'payment_terms_days' => 'integer',
        'amount' => 'decimal:4',
        'subtotal' => 'decimal:4',
        'tax_total' => 'decimal:4',
        'nonrecoverable_tax_amount' => 'decimal:4',
        'freight_amount' => 'decimal:4',
        'landed_cost_total' => 'decimal:4',
        'matched_grn_amount' => 'decimal:4',
        'variance_amount' => 'decimal:4',
        'journal_entry_id' => 'string',
        'prepared_by' => 'string',
        'submitted_by' => 'string',
        'approved_by' => 'string',
        'posted_by' => 'string',
        'disputed_by' => 'string',
        'cancelled_by' => 'string',
        'variance_override_by' => 'string',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'posted_at' => 'datetime',
        'disputed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'supplier_snapshot' => 'array',
    ];

    public function totalKobo(): int
    {
        return JournalLine::toKobo((string) $this->amount);
    }

    public function landedCostKobo(): int
    {
        return JournalLine::toKobo((string) $this->landed_cost_total);
    }

    public function taxKobo(): int
    {
        return JournalLine::toKobo((string) $this->tax_total);
    }

    public function matchedGrnKobo(): int
    {
        return JournalLine::toKobo((string) $this->matched_grn_amount);
    }

    public function varianceKobo(): int
    {
        return JournalLine::toKobo((string) $this->variance_amount);
    }

    /**
     * @param  Builder<Invoice>  $query
     * @return Builder<Invoice>
     */
    public function scopeSupplierBills(Builder $query): Builder
    {
        return $query->whereNotNull('supplier_id');
    }

    /** @return BelongsTo<User, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return HasMany<InvoiceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('line_number');
    }

    /** @return HasManyThrough<InvoiceGrnAllocation, InvoiceItem, $this> */
    public function grnAllocations(): HasManyThrough
    {
        return $this->hasManyThrough(InvoiceGrnAllocation::class, InvoiceItem::class, 'invoice_id', 'invoice_item_id');
    }

    /** @return HasMany<SupplierInvoicePayable, $this> */
    public function payableAllocations(): HasMany
    {
        return $this->hasMany(SupplierInvoicePayable::class);
    }

    /** @return HasMany<InvoiceAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(InvoiceAttachment::class)->latest();
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
