<?php

namespace App\Models;

use App\Commerce\OrderStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
