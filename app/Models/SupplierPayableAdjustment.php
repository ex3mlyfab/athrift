<?php

namespace App\Models;

use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use Database\Factories\SupplierPayableAdjustmentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $supplier_payable_id
 * @property string $type
 * @property string $direction
 * @property string $amount
 * @property string|null $source_type
 * @property string|null $source_id
 * @property string|null $journal_entry_id
 * @property string $idempotency_key
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property-read SupplierPayable $supplierPayable
 * @property-read Model|null $source
 * @property-read JournalEntry|null $journalEntry
 * @property-read User|null $creator
 */
class SupplierPayableAdjustment extends Model
{
    /** @use HasFactory<SupplierPayableAdjustmentFactory> */
    use HasFactory;

    use HasUlids;

    public $timestamps = false;

    protected $fillable = [
        'supplier_payable_id',
        'type',
        'direction',
        'amount',
        'source_type',
        'source_id',
        'journal_entry_id',
        'idempotency_key',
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
            throw new InvalidProcurementStateException('Supplier payable adjustments are append-only.');
        });

        static::deleting(function (): void {
            throw new InvalidProcurementStateException('Supplier payable adjustments cannot be deleted.');
        });
    }

    public function amountKobo(): int
    {
        return JournalLine::toKobo((string) $this->amount);
    }

    /** @return BelongsTo<SupplierPayable, $this> */
    public function supplierPayable(): BelongsTo
    {
        return $this->belongsTo(SupplierPayable::class);
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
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
}
