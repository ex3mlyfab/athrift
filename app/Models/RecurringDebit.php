<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecurringDebit extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected $casts = [
        'next_run_date' => 'date',
    ];

    public function userSavingsAccount(): BelongsTo
    {
        return $this->belongsTo(UserSavingsAccount::class);
    }
}
