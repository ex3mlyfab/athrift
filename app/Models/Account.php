<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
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
            ->whereHas('journalEntry', fn ($query) => $query->onLedger())
            ->exists();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Account::class, 'parent_id');
    }

    public function ledgerLines(): HasMany
    {
        return $this->hasMany(LedgerLine::class);
    }
}
