<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use HasUlids;

    protected $fillable = [
        'name',
        'contact_person',
        'email',
        'phone',
        'address',
        'account_details',
        'tax_id',
        'status',
    ];

    protected $casts = [
        'account_details' => 'array',
    ];
}
