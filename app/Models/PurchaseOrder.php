<?php

namespace App\Models;

use App\Accounting\JournalLine;
use App\Enums\PurchaseOrderStatus;
use Database\Factories\PurchaseOrderFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $po_number
 * @property string $supplier_id
 * @property string $store_id
 * @property string $status
 * @property int $revision_number
 * @property string|null $pending_revision_id
 * @property Carbon $order_date
 * @property Carbon|null $expected_date
 * @property int $payment_terms_days
 * @property string $currency
 * @property array<string, mixed> $supplier_snapshot
 * @property array<string, mixed> $store_snapshot
 * @property string $subtotal
 * @property string $tax_total
 * @property string $total
 * @property string|null $notes
 * @property string $created_by
 * @property string|null $submitted_by
 * @property string|null $approved_by
 * @property string|null $rejected_by
 * @property string|null $cancelled_by
 * @property string|null $closed_by
 * @property Carbon|null $submitted_at
 * @property Carbon|null $approved_at
 * @property Carbon|null $rejected_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $closed_at
 * @property string|null $rejection_reason
 * @property string|null $cancellation_reason
 * @property string|null $closure_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Supplier $supplier
 * @property-read Store $store
 * @property-read Collection<int, PurchaseOrderItem> $items
 * @property-read Collection<int, PurchaseOrderRevision> $revisions
 * @property-read PurchaseOrderRevision|null $pendingRevision
 * @property-read Collection<int, GoodsReceivedNote> $goodsReceivedNotes
 * @property-read User $creator
 * @property-read User|null $submitter
 * @property-read User|null $approver
 * @property-read User|null $rejector
 * @property-read User|null $canceller
 * @property-read User|null $closer
 */
class PurchaseOrder extends Model
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'po_number',
        'supplier_id',
        'store_id',
        'status',
        'revision_number',
        'pending_revision_id',
        'order_date',
        'expected_date',
        'payment_terms_days',
        'currency',
        'supplier_snapshot',
        'store_snapshot',
        'subtotal',
        'tax_total',
        'total',
        'notes',
        'created_by',
        'submitted_by',
        'approved_by',
        'rejected_by',
        'cancelled_by',
        'closed_by',
        'submitted_at',
        'approved_at',
        'rejected_at',
        'cancelled_at',
        'closed_at',
        'rejection_reason',
        'cancellation_reason',
        'closure_reason',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'expected_date' => 'date',
            'supplier_snapshot' => 'array',
            'store_snapshot' => 'array',
            'subtotal' => 'decimal:4',
            'tax_total' => 'decimal:4',
            'total' => 'decimal:4',
            'revision_number' => 'integer',
            'payment_terms_days' => 'integer',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function totalKobo(): int
    {
        return JournalLine::toKobo((string) $this->total);
    }

    public function statusEnum(): PurchaseOrderStatus
    {
        return PurchaseOrderStatus::from($this->status);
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

    /** @return HasMany<PurchaseOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('line_number');
    }

    /** @return HasMany<PurchaseOrderRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(PurchaseOrderRevision::class)->orderByDesc('revision_number');
    }

    /** @return HasOne<PurchaseOrderRevision, $this> */
    public function pendingRevision(): HasOne
    {
        return $this->hasOne(PurchaseOrderRevision::class)->where('status', 'pending');
    }

    /** @return HasMany<GoodsReceivedNote, $this> */
    public function goodsReceivedNotes(): HasMany
    {
        return $this->hasMany(GoodsReceivedNote::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function rejector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
