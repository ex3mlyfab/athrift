<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\FiscalPeriodFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FiscalPeriod extends Model
{
    /** @use HasFactory<FiscalPeriodFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'name',
        'starts_on',
        'ends_on',
        'status',
        'closed_at',
        'closed_by',
    ];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'closed_at' => 'datetime',
    ];

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'open');
    }

    public function contains(CarbonInterface $date): bool
    {
        return $this->starts_on->lte($date->copy()->startOfDay())
            && $this->ends_on->gte($date->copy()->startOfDay());
    }
}
