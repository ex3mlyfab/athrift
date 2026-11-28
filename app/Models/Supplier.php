<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $name
 * @property string|null $contact_person
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address
 * @property array<string, mixed>|null $account_details
 * @property string|null $tax_id
 * @property string $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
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
