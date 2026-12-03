<?php

namespace App\Models;

use App\Commerce\Exceptions\InvalidProcurementStateException;
use Database\Factories\PurchaseOrderRevisionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $purchase_order_id
 * @property int $revision_number
 * @property string $status
 * @property string $reason
 * @property array<string, mixed> $before_snapshot
 * @property array<string, mixed> $after_snapshot
 * @property string $created_by
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PurchaseOrder $purchaseOrder
 * @property-read User $creator
 * @property-read User|null $decider
 */
class PurchaseOrderRevision extends Model
{
    /** @use HasFactory<PurchaseOrderRevisionFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'purchase_order_id',
        'revision_number',
        'status',
        'reason',
        'before_snapshot',
        'after_snapshot',
        'created_by',
        'decided_by',
        'decided_at',
        'decision_reason',
    ];

    protected function casts(): array
    {
        return [
            'before_snapshot' => 'array',
            'after_snapshot' => 'array',
            'decided_at' => 'datetime',
            'revision_number' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (PurchaseOrderRevision $revision): void {
            foreach (['purchase_order_id', 'revision_number', 'reason', 'before_snapshot', 'after_snapshot', 'created_by'] as $attribute) {
                if ($revision->isDirty($attribute)) {
                    throw new InvalidProcurementStateException('Purchase order revision snapshots are immutable.');
                }
            }
        });

        static::deleting(function (): void {
            throw new InvalidProcurementStateException('Purchase order revisions cannot be deleted.');
        });
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
