<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $reference
 * @property string $description
 * @property Carbon $transaction_date
 * @property string $status 'draft' | 'posted' | 'reversed' | 'void'
 * @property string|null $created_by
 * @property string|null $posted_by
 * @property Carbon|null $posted_at
 * @property string|null $idempotency_key
 * @property string|null $payload_hash
 * @property string|null $fiscal_period_id
 * @property string|null $reversal_of_id
 * @property string|null $reversal_reason
 * @property string|null $source_type
 * @property string|null $source_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $creator
 * @property-read User|null $postedBy
 * @property-read FiscalPeriod|null $fiscalPeriod
 * @property-read JournalEntry|null $reversalOf
 * @property-read Collection<int, JournalEntry> $reversals
 * @property-read Model|null $source
 * @property-read Collection<int, LedgerLine> $lines
 */
class JournalEntry extends Model
{
    use HasUlids;

    /**
     * Statuses that have hit the ledger. Reversals stay visible so the
     * mirror-image entries net to zero.
     *
     * @var list<string>
     */
    public const LEDGER_STATUSES = ['posted', 'reversed'];

    protected $fillable = [
        'reference',
        'description',
        'transaction_date',
        'status',
        'created_by',
        'posted_by',
        'posted_at',
        'idempotency_key',
        'payload_hash',
        'fiscal_period_id',
        'reversal_of_id',
        'reversal_reason',
        'source_type',
        'source_id',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'posted_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * @return BelongsTo<FiscalPeriod, $this>
     */
    public function fiscalPeriod(): BelongsTo
    {
        return $this->belongsTo(FiscalPeriod::class);
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    /**
     * @return HasMany<JournalEntry, $this>
     */
    public function reversals(): HasMany
    {
        return $this->hasMany(self::class, 'reversal_of_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return HasMany<LedgerLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(LedgerLine::class);
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopePosted(Builder $query): Builder
    {
        return $query->where('status', 'posted');
    }

    /**
     * Entries that have hit the ledger. Reversed originals stay on the ledger
     * so their mirror-image reversal nets them to zero.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeOnLedger(Builder $query): Builder
    {
        return $query->whereIn('status', self::LEDGER_STATUSES);
    }
}
