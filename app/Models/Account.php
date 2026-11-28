<?php

namespace App\Models;

use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $code
 * @property string $name
 * @property string $type 'asset' | 'liability' | 'equity' | 'revenue' | 'expense'
 * @property string $normal_balance 'debit' | 'credit'
 * @property bool $is_postable
 * @property string|null $parent_id
 * @property string|null $description
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Account|null $parent
 * @property-read Collection<int, Account> $children
 * @property-read Collection<int, LedgerLine> $ledgerLines
 */
class Account extends Model
{
    /** @use HasFactory<AccountFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'code',
        'name',
        'type',
        'normal_balance',
        'is_postable',
        'parent_id',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_postable' => 'boolean',
    ];

    /**
     * Normal balance is derived from the account type unless explicitly stored.
     */
    public function getNormalBalanceAttribute(?string $value): string
    {
        return $value ?? (in_array($this->type, ['liability', 'equity', 'revenue'], true) ? 'credit' : 'debit');
    }

    public function hasPostedLines(): bool
    {
        return $this->ledgerLines()
            ->whereHas('journalEntry', fn ($query) => $query->whereIn('status', JournalEntry::LEDGER_STATUSES))
            ->exists();
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }

    /**
     * @return HasMany<Account, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Account::class, 'parent_id');
    }

    /**
     * @return HasMany<LedgerLine, $this>
     */
    public function ledgerLines(): HasMany
    {
        return $this->hasMany(LedgerLine::class);
    }
}
