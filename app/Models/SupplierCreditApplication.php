<?php

namespace App\Models;

use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use Database\Factories\SupplierCreditApplicationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $application_number
 * @property string $supplier_credit_id
 * @property string $supplier_id
 * @property string $supplier_payable_id
 * @property string $amount
 * @property Carbon $created_at
 * @property-read SupplierCredit $credit
 * @property-read SupplierPayable|null $payable
 * @property-read JournalEntry|null $journalEntry
 * @property-read User|null $creator
 */
class SupplierCreditApplication extends Model
{
    /** @use HasFactory<SupplierCreditApplicationFactory> */
    use HasFactory;

    use HasUlids;

    public $timestamps = false;

    protected $fillable = [
        'application_number',
        'supplier_credit_id',
        'supplier_id',
        'supplier_payable_id',
        'amount',
        'journal_entry_id',
        'idempotency_key',
        'request_hash',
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
            throw new InvalidProcurementStateException('Supplier credit applications are append-only.');
        });

        static::deleting(function (): void {
            throw new InvalidProcurementStateException('Supplier credit applications cannot be deleted.');
        });
    }

    public function amountKobo(): int
    {
        return JournalLine::toKobo((string) $this->amount);
    }

    /** @return BelongsTo<SupplierCredit, $this> */
    public function credit(): BelongsTo
    {
        return $this->belongsTo(SupplierCredit::class, 'supplier_credit_id');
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

    /** @return HasOne<SupplierCreditTransaction, $this> */
    public function transaction(): HasOne
    {
        return $this->hasOne(SupplierCreditTransaction::class, 'supplier_credit_application_id');
    }
}
