<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $sale_id
 * @property string $method
 * @property string $amount
 * @property string $status
 * @property string|null $reference
 * @property string $idempotency_key
 * @property string|null $confirmed_by
 * @property Carbon|null $confirmed_at
 * @property string|null $journal_entry_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Sale $sale
 * @property-read User|null $confirmer
 * @property-read JournalEntry|null $journalEntry
 */
class SalePayment extends Model
{
    use HasUlids;

    protected $fillable = [
        'sale_id',
        'method',
        'amount',
        'status',
        'reference',
        'idempotency_key',
        'confirmed_by',
        'confirmed_at',
        'journal_entry_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'confirmed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
