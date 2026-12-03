<?php

namespace App\Models;

use App\Accounting\JournalLine;
use Database\Factories\SupplierPayableFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $supplier_id
 * @property string|null $source_type
 * @property string|null $source_id
 * @property string $document_type
 * @property string $document_number
 * @property Carbon $document_date
 * @property Carbon $due_date
 * @property string $original_amount
 * @property string $recognized_amount
 * @property string $settled_amount
 * @property string $outstanding_amount
 * @property string $status
 * @property string|null $journal_entry_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Supplier $supplier
 * @property-read Model|null $source
 * @property-read JournalEntry|null $journalEntry
 * @property-read Collection<int, SupplierPayableAdjustment> $adjustments
 * @property-read Collection<int, SupplierPaymentAllocation> $paymentAllocations
 * @property-read Collection<int, SupplierAdvanceApplication> $advanceApplications
 * @property-read Collection<int, SupplierCreditApplication> $creditApplications
 */
class SupplierPayable extends Model
{
    /** @use HasFactory<SupplierPayableFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'supplier_id',
        'source_type',
        'source_id',
        'document_type',
        'document_number',
        'document_date',
        'due_date',
        'original_amount',
        'recognized_amount',
        'settled_amount',
        'outstanding_amount',
        'status',
        'journal_entry_id',
    ];

    protected $casts = [
        'document_date' => 'date',
        'due_date' => 'date',
        'original_amount' => 'decimal:4',
        'recognized_amount' => 'decimal:4',
        'settled_amount' => 'decimal:4',
        'outstanding_amount' => 'decimal:4',
    ];

    public function originalKobo(): int
    {
        return JournalLine::toKobo((string) $this->original_amount);
    }

    public function recognizedKobo(): int
    {
        return JournalLine::toKobo((string) $this->recognized_amount);
    }

    public function settledKobo(): int
    {
        return JournalLine::toKobo((string) $this->settled_amount);
    }

    public function outstandingKobo(): int
    {
        return JournalLine::toKobo((string) $this->outstanding_amount);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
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

    /** @return HasMany<SupplierPayableAdjustment, $this> */
    public function adjustments(): HasMany
    {
        return $this->hasMany(SupplierPayableAdjustment::class);
    }

    /** @return HasMany<SupplierPaymentAllocation, $this> */
    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    /** @return HasMany<SupplierAdvanceApplication, $this> */
    public function advanceApplications(): HasMany
    {
        return $this->hasMany(SupplierAdvanceApplication::class);
    }

    /** @return HasMany<SupplierCreditApplication, $this> */
    public function creditApplications(): HasMany
    {
        return $this->hasMany(SupplierCreditApplication::class);
    }

    /**
     * @param  Builder<SupplierPayable>  $query
     * @return Builder<SupplierPayable>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', ['open', 'partially_settled']);
    }
}
