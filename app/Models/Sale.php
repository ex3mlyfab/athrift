<?php

namespace App\Models;

use App\Commerce\OrderStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string|null $order_no
 * @property string|null $member_id
 * @property string|null $customer_name
 * @property string|null $customer_phone
 * @property string $sale_type
 * @property string $channel
 * @property string|null $payment_method
 * @property string $payment_status
 * @property string $total_amount
 * @property string $subtotal
 * @property string $discount_total
 * @property string $delivery_fee
 * @property string $fulfilment_type
 * @property string|null $delivery_address
 * @property string $status
 * @property Carbon $sale_date
 * @property Carbon|null $placed_at
 * @property Carbon|null $fulfilled_at
 * @property Carbon|null $cancelled_at
 * @property string|null $notes
 * @property string|null $processed_by
 * @property string|null $loan_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $member
 * @property-read Collection<int, SaleItem> $items
 * @property-read Collection<int, SalePayment> $payments
 * @property-read Collection<int, SaleReturn> $returns
 * @property-read User|null $processor
 * @property-read Loan|null $loan
 */
class Sale extends Model
{
    use HasUlids;

    protected $fillable = [
        'order_no',
        'member_id',
        'customer_name',
        'customer_phone',
        'sale_type',
        'channel',
        'payment_method',
        'payment_status',
        'total_amount',
        'subtotal',
        'discount_total',
        'delivery_fee',
        'fulfilment_type',
        'delivery_address',
        'status',
        'sale_date',
        'placed_at',
        'fulfilled_at',
        'cancelled_at',
        'notes',
        'processed_by',
        'loan_id',
    ];

    protected $casts = [
        'total_amount' => 'decimal:4',
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'sale_date' => 'datetime',
        'placed_at' => 'datetime',
        'fulfilled_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function statusEnum(): ?OrderStatus
    {
        return OrderStatus::tryFrom((string) $this->status);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    /**
     * @return HasMany<SaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /**
     * @return HasMany<SalePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    /**
     * @return HasMany<SaleReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }

    /** @return HasOne<MemberReceivable, $this> */
    public function creditSaleReceivable(): HasOne
    {
        return $this->hasOne(MemberReceivable::class, 'source_id', 'id')
            ->where('type', MemberReceivable::TYPE_CREDIT_SALE);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /**
     * @return BelongsTo<Loan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
