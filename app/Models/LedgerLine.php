<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class LedgerLine extends Model
{
    use HasUlids;

    public $timestamps = false; // Ledger is immutable, handled by recorded_at

    protected $fillable = [
        'journal_entry_id',
        'account_id',
        'member_id',
        'type',
        'amount',
        'currency',
        'memo',
        'reference_type',
        'reference_id',
        'balance_after',
        'recorded_at',
    ];

    protected $casts = [
        'amount' => 'decimal:4',
        'balance_after' => 'decimal:4',
        'recorded_at' => 'datetime',
    ];

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function scopePosted(Builder $query): Builder
    {
        return $query->whereHas('journalEntry', fn (Builder $journal) => $journal->onLedger());
    }
}
