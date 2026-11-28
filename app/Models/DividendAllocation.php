<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\DividendAllocationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One member's pro-rata share of a declared dividend.
 *
 * @property string $id ULID
 * @property string $dividend_id
 * @property string $user_id
 * @property int $shares_held
 * @property string $amount
 * @property string $wht_amount
 * @property string $status 'pending' | 'paid'
 * @property Carbon|null $paid_at
 * @property string|null $journal_entry_id
 * @property-read Dividend $dividend
 * @property-read User $user
 * @property-read JournalEntry|null $journalEntry
 */
class DividendAllocation extends Model
{
    /** @use HasFactory<DividendAllocationFactory> */
    use HasFactory, HasUlids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    protected $fillable = [
        'dividend_id',
        'user_id',
        'shares_held',
        'amount',
        'wht_amount',
        'status',
        'paid_at',
        'journal_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'shares_held' => 'integer',
            'amount' => 'decimal:2',
            'wht_amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function amountKobo(): int
    {
        return (int) round((float) $this->amount * 100);
    }

    public function whtKobo(): int
    {
        return (int) round((float) $this->wht_amount * 100);
    }

    public function netKobo(): int
    {
        return max(0, $this->amountKobo() - $this->whtKobo());
    }

    /**
     * @return BelongsTo<Dividend, $this>
     */
    public function dividend(): BelongsTo
    {
        return $this->belongsTo(Dividend::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
