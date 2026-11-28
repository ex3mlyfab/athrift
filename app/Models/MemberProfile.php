<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $user_id
 * @property Carbon|null $date_of_birth
 * @property string|null $gender
 * @property string|null $residential_address
 * @property string|null $identification_type
 * @property string|null $identification_number
 * @property string|null $identification_document_path
 * @property string|null $next_of_kin_name
 * @property string|null $next_of_kin_phone
 * @property string $kyc_status
 * @property string|null $department
 * @property string|null $position
 * @property string|null $cadre
 * @property string|null $level
 * @property string|null $grade
 * @property string|null $guarantors_document_path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User $user
 * @property-read Collection<int, Guarantor> $guarantors
 */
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Guarantor, $this>
     */
    public function guarantors(): HasMany
    {
        return $this->hasMany(Guarantor::class);
    }
}
