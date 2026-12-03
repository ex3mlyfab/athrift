<?php

namespace App\Models;

use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use Database\Factories\SupplierWhtRemittanceItemFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $supplier_wht_remittance_id
 * @property string $supplier_payment_allocation_id
 * @property string $amount
 * @property Carbon $created_at
 * @property-read SupplierWhtRemittance $remittance
 * @property-read SupplierPaymentAllocation $allocation
 */
class SupplierWhtRemittanceItem extends Model
{
    /** @use HasFactory<SupplierWhtRemittanceItemFactory> */
    use HasFactory;

    use HasUlids;

    public $timestamps = false;

    protected $fillable = [
        'supplier_wht_remittance_id',
        'supplier_payment_allocation_id',
        'amount',
        'created_at',
    ];

    protected $casts = [
        'amount' => 'decimal:4',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new InvalidProcurementStateException('Supplier WHT remittance items are append-only.');
        });

        static::deleting(function (): void {
            throw new InvalidProcurementStateException('Supplier WHT remittance items cannot be deleted.');
        });
    }

    public function amountKobo(): int
    {
        return JournalLine::toKobo((string) $this->amount);
    }

    /** @return BelongsTo<SupplierWhtRemittance, $this> */
    public function remittance(): BelongsTo
    {
        return $this->belongsTo(SupplierWhtRemittance::class);
    }

    /** @return BelongsTo<SupplierPaymentAllocation, $this> */
    public function allocation(): BelongsTo
    {
        return $this->belongsTo(SupplierPaymentAllocation::class, 'supplier_payment_allocation_id');
    }
}
