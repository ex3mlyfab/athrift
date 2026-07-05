<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class MemberProfile extends Model
{
    use HasUlids, SoftDeletes;

    protected $fillable = [
        'user_id',
        'date_of_birth',
        'gender',
        'residential_address',
        'identification_type',
        'identification_number',
        'identification_document_path',
        'next_of_kin_name',
        'next_of_kin_phone',
        'kyc_status',
        'department',
        'position',
        'cadre',
        'level',
        'grade',
        'guarantors_document_path',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function guarantors()
    {
        return $this->hasMany(Guarantor::class);
    }
}
