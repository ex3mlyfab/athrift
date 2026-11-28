<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $sale_id
 * @property string $return_no
 * @property string $reason
 * @property string $status
 * @property string|null $refund_method
 * @property string $refund_amount
 * @property string|null $requested_by
 * @property string|null $approved_by
 * @property string|null $journal_entry_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Sale $sale
 * @property-read Collection<int, SaleReturnItem> $items
 * @property-read User|null $requester
 * @property-read User|null $approver
 */
class SaleReturn extends Model
{
    use HasUlids;

    protected $fillable = [
        'sale_id',
        'return_no',
        'reason',
        'status',
        'refund_method',
        'refund_amount',
        'requested_by',
        'approved_by',
        'journal_entry_id',
    ];

    protected $casts = [
        'refund_amount' => 'decimal:2',
    ];

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return HasMany<SaleReturnItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
