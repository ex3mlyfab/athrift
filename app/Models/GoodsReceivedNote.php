<?php

namespace App\Models;

use App\Accounting\JournalLine;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $id
 * @property string $supplier_id
 * @property string $store_id
 * @property string|null $purchase_order_id
 * @property string $grn_number
 * @property string $status
 * @property string $received_by_id
 * @property string|null $confirmed_by_id
 * @property string|null $journal_entry_id
 * @property string|null $reversal_journal_entry_id
 * @property Carbon $received_date
 * @property Carbon|null $confirmed_at
 * @property string|null $cancelled_by_id
 * @property Carbon|null $cancelled_at
 * @property string|null $cancellation_reason
 * @property string|null $reversed_by_id
 * @property Carbon|null $reversed_at
 * @property string|null $reversal_reason
 * @property int $payment_terms_days
 * @property array<string, mixed>|null $supplier_snapshot
 * @property array<string, mixed>|null $store_snapshot
 * @property string $subtotal
 * @property string $tax_total
 * @property string $freight_amount
 * @property string $nonrecoverable_tax_amount
 * @property string $additional_nonrecoverable_tax_amount
 * @property string $landed_cost_total
 * @property string $total
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Supplier $supplier
 * @property-read Store $store
 * @property-read PurchaseOrder|null $purchaseOrder
 * @property-read User $receivedBy
 * @property-read User|null $confirmedBy
 * @property-read User|null $cancelledBy
 * @property-read User|null $reversedBy
 * @property-read JournalEntry|null $journalEntry
 * @property-read JournalEntry|null $reversalJournalEntry
 * @property-read Collection<int, GoodsReceivedNoteItem> $items
 * @property-read Collection<int, ProductBatch> $batches
 * @property-read Collection<int, PaymentVoucher> $paymentVouchers
 */
class GoodsReceivedNote extends Model
{
    use HasUlids;

    public const PREPARED_STATUSES = ['draft', 'received'];

    protected $fillable = [
        'supplier_id',
        'store_id',
        'purchase_order_id',
        'grn_number',
        'status',
        'received_by_id',
        'confirmed_by_id',
        'journal_entry_id',
        'reversal_journal_entry_id',
        'confirmed_at',
        'cancelled_by_id',
        'cancelled_at',
        'cancellation_reason',
        'reversed_by_id',
        'reversed_at',
        'reversal_reason',
        'received_date',
        'payment_terms_days',
        'supplier_snapshot',
        'store_snapshot',
        'subtotal',
        'tax_total',
        'freight_amount',
        'nonrecoverable_tax_amount',
        'additional_nonrecoverable_tax_amount',
        'landed_cost_total',
        'total',
        'notes',
    ];

    protected $casts = [
        'received_date' => 'date',
        'confirmed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'reversed_at' => 'datetime',
        'payment_terms_days' => 'integer',
        'supplier_snapshot' => 'array',
        'store_snapshot' => 'array',
        'subtotal' => 'decimal:4',
        'tax_total' => 'decimal:4',
        'freight_amount' => 'decimal:4',
        'nonrecoverable_tax_amount' => 'decimal:4',
        'additional_nonrecoverable_tax_amount' => 'decimal:4',
        'landed_cost_total' => 'decimal:4',
        'total' => 'decimal:4',
    ];

    protected static function booted(): void
    {
        static::creating(function (GoodsReceivedNote $grn): void {
            if (empty($grn->grn_number)) {
                $grn->grn_number = 'GRN-'.now()->format('Y').'-'.strtoupper((string) Str::ulid());
            }
        });
    }

    public function isPrepared(): bool
    {
        return in_array($this->status, self::PREPARED_STATUSES, true);
    }

    public function isConfirmed(): bool
    {
        return $this->status === 'confirmed';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function isReversed(): bool
    {
        return $this->status === 'reversed';
    }

    public function totalKobo(): int
    {
        return JournalLine::toKobo((string) $this->total);
    }

    public function landedCostKobo(): int
    {
        return JournalLine::toKobo((string) $this->landed_cost_total);
    }

    public function taxKobo(): int
    {
        return JournalLine::toKobo((string) $this->tax_total);
    }

    /** @return HasOne<SupplierPayable, $this> */
    public function supplierPayable(): HasOne
    {
        return $this->hasOne(SupplierPayable::class, 'source_id', 'id')
            ->where('source_type', $this->getMorphClass());
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_id');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_id');
    }

    /** @return BelongsTo<User, $this> */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function reversalJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_journal_entry_id');
    }

    /** @return HasMany<GoodsReceivedNoteItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceivedNoteItem::class)->orderBy('id');
    }

    /** @return HasManyThrough<ProductBatch, GoodsReceivedNoteItem, $this> */
    public function batches(): HasManyThrough
    {
        return $this->hasManyThrough(ProductBatch::class, GoodsReceivedNoteItem::class, 'goods_received_note_id', 'goods_received_note_item_id');
    }

    /** @return HasMany<PaymentVoucher, $this> */
    public function paymentVouchers(): HasMany
    {
        return $this->hasMany(PaymentVoucher::class, 'grn_id');
    }
}
