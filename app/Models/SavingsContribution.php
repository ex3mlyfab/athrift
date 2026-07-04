<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavingsContribution extends Model
{
    use HasUlids;

    protected $guarded = [];

    public function userSavingsAccount(): BelongsTo
    {
        return $this->belongsTo(UserSavingsAccount::class);
    }
}
