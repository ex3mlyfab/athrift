<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\DividendFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A declared dividend for one financial year.
 *
 * @property string $id ULID
 * @property string $reference
 * @property string $financial_year
 * @property Carbon $basis_date
 * @property string $total_amount
 * @property int $total_shares
 * @property string $wht_rate
 * @property string $wht_total
 * @property Carbon|null $wht_remitted_at
 * @property string|null $wht_remittance_entry_id
 * @property string $status 'declared' | 'completed'
 * @property string|null $declared_by_id
 * @property string|null $journal_entry_id
 * @property string|null $notes
 * @property-read Collection<int, DividendAllocation> $allocations
 * @property-read User|null $declaredBy
 * @property-read JournalEntry|null $journalEntry
 * @property-read JournalEntry|null $whtRemittanceEntry
 */
class Dividend extends Model
{
    /** @use HasFactory<DividendFactory> */
    use HasFactory, HasUlids;

    public const STATUS_DECLARED = 'declared';

    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'reference',
        'financial_year',
        'basis_date',
        'total_amount',
        'total_shares',
        'wht_rate',
        'wht_total',
        'wht_remitted_at',
        'wht_remittance_entry_id',
        'status',
        'declared_by_id',
        'journal_entry_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'basis_date' => 'date',
            'total_amount' => 'decimal:2',
            'total_shares' => 'integer',
            'wht_rate' => 'decimal:2',
            'wht_total' => 'decimal:2',
            'wht_remitted_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<DividendAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(DividendAllocation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function declaredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'declared_by_id');
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function whtRemittanceEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'wht_remittance_entry_id');
    }
}
