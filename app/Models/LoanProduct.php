<?php

namespace App\Models;

use Database\Factories\LoanProductFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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
