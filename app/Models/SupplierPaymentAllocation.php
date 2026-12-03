<?php

namespace App\Models;

use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use Database\Factories\SupplierPaymentAllocationFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $payment_voucher_id
 * @property string $supplier_payable_id
 * @property string $amount
 * @property string $wht_amount
 * @property string|null $reversal_of_id
 * @property string $idempotency_key
 * @property Carbon $created_at
 * @property-read PaymentVoucher $paymentVoucher
 * @property-read SupplierPayable $supplierPayable
 * @property-read SupplierPaymentAllocation|null $reversalOf
 * @property-read Collection<int, SupplierPaymentAllocation> $reversals
 */
class SupplierPaymentAllocation extends Model
{
    /** @use HasFactory<SupplierPaymentAllocationFactory> */
    use HasFactory;

    use HasUlids;

    public $timestamps = false;

    protected $fillable = [
        'payment_voucher_id',
        'supplier_payable_id',
        'amount',
        'wht_amount',
        'reversal_of_id',
        'idempotency_key',
        'created_at',
    ];

    protected $casts = [
        'amount' => 'decimal:4',
        'wht_amount' => 'decimal:4',
        'created_at' => 'datetime',
    ];

    public function amountKobo(): int
    {
        return JournalLine::toKobo((string) $this->amount);
    }

    public function whtKobo(): int
    {
        return JournalLine::toKobo((string) $this->wht_amount);
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new InvalidProcurementStateException('Supplier payment allocations are append-only.');
        });

        static::deleting(function (): void {
            throw new InvalidProcurementStateException('Supplier payment allocations cannot be deleted.');
        });
    }

    /** @return BelongsTo<PaymentVoucher, $this> */
    public function paymentVoucher(): BelongsTo
    {
        return $this->belongsTo(PaymentVoucher::class);
    }

    /** @return BelongsTo<SupplierPayable, $this> */
    public function supplierPayable(): BelongsTo
    {
        return $this->belongsTo(SupplierPayable::class);
    }

    /** @return BelongsTo<SupplierPaymentAllocation, $this> */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    /** @return HasMany<SupplierPaymentAllocation, $this> */
    public function reversals(): HasMany
    {
        return $this->hasMany(self::class, 'reversal_of_id');
    }

    /** @return HasMany<SupplierWhtRemittanceItem, $this> */
    public function whtRemittanceItems(): HasMany
    {
        return $this->hasMany(SupplierWhtRemittanceItem::class, 'supplier_payment_allocation_id');
    }
}
