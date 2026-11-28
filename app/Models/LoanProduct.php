<?php

namespace App\Models;

use Database\Factories\LoanProductFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $name
 * @property string $type
 * @property string $interest_rate
 * @property string $processing_fee
 * @property int $max_tenure_months
 * @property string|null $max_amount
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LoanProduct extends Model
{
    /** @use HasFactory<LoanProductFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'name',
        'type',
        'interest_rate',
        'processing_fee',
        'max_tenure_months',
        'max_amount',
        'is_active',
    ];

    protected $casts = [
        'interest_rate' => 'decimal:2',
        'processing_fee' => 'decimal:2',
        'max_amount' => 'decimal:2',
        'is_active' => 'boolean',
    ];
}
