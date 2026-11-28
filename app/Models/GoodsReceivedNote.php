<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $supplier_id
 * @property string $store_id
 * @property string $grn_number
 * @property string $status
 * @property string $received_by_id
 * @property string|null $confirmed_by_id
 * @property Carbon $received_date
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Supplier $supplier
 * @property-read Store $store
 * @property-read User|null $receivedBy
 * @property-read User|null $confirmedBy
 * @property-read Collection<int, GoodsReceivedNoteItem> $items
 * @property-read PaymentVoucher|null $paymentVoucher
 */
class GoodsReceivedNote extends Model
{
    use HasUlids;

    protected $fillable = [
        'supplier_id',
        'store_id',
        'grn_number',
        'status',
        'received_by_id',
        'confirmed_by_id',
        'received_date',
        'notes',
    ];

    protected $casts = [
        'received_date' => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(function (GoodsReceivedNote $grn) {
            if (empty($grn->grn_number)) {
                $grn->grn_number = 'GRN-'.strtoupper(substr(uniqid(), -6));
            }
        });
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_id');
    }

    /**
     * @return HasMany<GoodsReceivedNoteItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceivedNoteItem::class);
    }

    /**
     * @return HasOne<PaymentVoucher, $this>
     */
    public function paymentVoucher(): HasOne
    {
        return $this->hasOne(PaymentVoucher::class, 'grn_id');
    }
}
