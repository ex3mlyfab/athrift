<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $name
 * @property string $type
 * @property string $interest_rate
 * @property string $minimum_balance
 * @property bool $is_default
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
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
