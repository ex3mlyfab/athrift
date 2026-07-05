<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class SavingsPlan extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected $casts = [
        'is_default' => 'boolean',
    ];

    protected static function booted()
    {
        static::saving(function ($plan) {
            if ($plan->is_default) {
                static::where('is_default', true)
                    ->when($plan->id, fn ($q, $id) => $q->where('id', '!=', $id))
                    ->update(['is_default' => false]);
            }
        });
    }
}
