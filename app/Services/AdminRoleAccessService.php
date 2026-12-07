<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final class AdminRoleAccessService
{
    /**
     * @return Collection<int, Role>
     */
    public function assignableRoles(User $actor): Collection
    {
        if ($actor->hasRole('super_admin')) {
            return Role::query()
                ->where('guard', 'admin')
                ->where('name', '!=', 'super_admin')
                ->orderBy('label')
                ->get();
        }

        $actor->loadMissing('roles.permissions');

        $permissionNames = $actor->roles
            ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
            ->unique()
            ->values();

        return Role::query()
            ->with('permissions:id,name')
            ->where('guard', 'admin')
            ->where('name', '!=', 'super_admin')
            ->orderBy('label')
            ->get()
            ->filter(fn (Role $role): bool => $role->permissions->every(
                fn (Permission $permission): bool => $permissionNames->contains($permission->name),
            ))
            ->values();
    }

    /**
     * @return list<string>
     */
    public function assignableRoleIds(User $actor): array
    {
        return $this->assignableRoles($actor)->pluck('id')->all();
    }
}
