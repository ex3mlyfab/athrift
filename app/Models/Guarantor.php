<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $member_profile_id
 * @property string $name
 * @property string $department
 * @property string $position
 * @property string $telephone
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read MemberProfile $memberProfile
 */
class Guarantor extends Model
{
    protected $fillable = [
        'member_profile_id',
        'name',
        'department',
        'position',
        'telephone',
    ];

    /**
     * @return BelongsTo<MemberProfile, $this>
     */
    public function memberProfile(): BelongsTo
    {
        return $this->belongsTo(MemberProfile::class);
    }
}
