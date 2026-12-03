<?php

namespace App\Models;

use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use Database\Factories\SupplierAdvanceApplicationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $application_number
 * @property string $supplier_advance_id
 * @property string $supplier_payable_id
 * @property string $amount
 * @property Carbon $created_at
 */
class SupplierAdvanceApplication extends Model
{
    /** @use HasFactory<SupplierAdvanceApplicationFactory> */
    use HasFactory;

    use HasUlids;

    public $timestamps = false;

    protected $fillable = [
        'application_number',
        'supplier_advance_id',
        'supplier_payable_id',
        'amount',
        'idempotency_key',
        'request_hash',
        'journal_entry_id',
        'created_by',
        'created_at',
    ];

    protected $casts = [
        'amount' => 'decimal:4',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new InvalidProcurementStateException('Supplier advance applications are append-only.');
        });

        static::deleting(function (): void {
            throw new InvalidProcurementStateException('Supplier advance applications cannot be deleted.');
        });
    }

    public function amountKobo(): int
    {
        return JournalLine::toKobo((string) $this->amount);
    }

    /** @return BelongsTo<SupplierAdvance, $this> */
    public function advance(): BelongsTo
    {
        return $this->belongsTo(SupplierAdvance::class, 'supplier_advance_id');
    }

    /** @return BelongsTo<SupplierPayable, $this> */
    public function payable(): BelongsTo
    {
        return $this->belongsTo(SupplierPayable::class, 'supplier_payable_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasOne<SupplierAdvanceTransaction, $this> */
    public function transaction(): HasOne
    {
        return $this->hasOne(SupplierAdvanceTransaction::class, 'supplier_advance_application_id');
    }
}
