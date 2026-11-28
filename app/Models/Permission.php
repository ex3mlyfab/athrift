<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Permission Eloquent model.
 *
 * Permissions use dot-notation naming: '{module}.{action}'
 * Examples: 'members.view', 'members.create', 'loans.approve', 'reports.export'
 *
 * @property string $id ULID
 * @property string $name Dot-notation permission name
 * @property string $module Module group (for UI matrix grouping)
 * @property string $label Human-readable label
 * @property string|null $description
 */
class Permission extends Model
{
    use HasUlids;

    protected $fillable = [
        'name',
        'module',
        'label',
        'description',
    ];

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permissions');
    }
}
