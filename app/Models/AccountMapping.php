<?php

namespace App\Models;

use Database\Factories\AccountMappingFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountMapping extends Model
{
    /** @use HasFactory<AccountMappingFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'purpose',
        'account_id',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
