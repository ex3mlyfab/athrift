<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ShareTransactionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's share purchase or refund in the append-only share register.
 *
 * `quantity` is signed: purchases are positive, refunds negative. `amount` is
 * always positive; the direction lives in `type` and `quantity`.
 *
 * @property string $id ULID
 * @property string $user_id
 * @property string $type 'purchase' | 'refund'
 * @property int $quantity
 * @property string $unit_price
 * @property string $amount
 * @property string $reference
 * @property string $idempotency_key
 * @property string|null $journal_entry_id
 * @property string|null $created_by_id
 * @property string|null $notes
 * @property-read User $user
 * @property-read JournalEntry|null $journalEntry
 * @property-read User|null $createdBy
 */
class ShareTransaction extends Model
{
    /** @use HasFactory<ShareTransactionFactory> */
    use HasFactory, HasUlids;

    public const TYPE_PURCHASE = 'purchase';

    public const TYPE_REFUND = 'refund';

    protected $fillable = [
        'user_id',
        'type',
        'quantity',
        'unit_price',
        'amount',
        'reference',
        'idempotency_key',
        'journal_entry_id',
        'created_by_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'amount' => 'decimal:2',
        ];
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
