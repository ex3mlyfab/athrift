<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Rbac;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Role Controller — RBAC role management for admins.
 *
 * Operations:
 *   - index: List all roles with permission counts
 *   - create/store: Create a custom role
 *   - edit/update: Update role details + sync permissions
 *   - destroy: Delete non-system roles
 *   - syncPermissions: Assign permissions to a role
 *   - assignToUser / removeFromUser: Manage user role assignments
 */
final class RoleController extends Controller
{
    public function index(): Response
    {
        $roles = Role::query()
            ->with('permissions')
            ->withCount('users')
            ->orderBy('guard')
            ->orderBy('label')
            ->get();

        return Inertia::render('admin/rbac/roles/index', [
            'roles' => $roles,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/rbac/roles/create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'regex:/^[a-z_]+$/', 'unique:roles'],
            'label' => ['required', 'string', 'max:100'],
            'guard' => ['required', 'in:admin,portal'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $role = Role::create([...$validated, 'is_system' => false]);

        ActivityLog::create([
            'actor_id' => Auth::guard('admin')->id(),
            'actor_type' => 'admin',
            'action' => 'role.created',
            'subject_type' => Role::class,
            'subject_id' => $role->id,
            'new_values' => $role->toArray(),
            'metadata' => app('audit.context', []),
            'occurred_at' => now(),
        ]);

        return redirect()->route('admin.rbac.roles.index')
            ->with('success', "Role [{$role->label}] created successfully.");
    }

    public function edit(Role $role): Response
    {
        return Inertia::render('admin/rbac/roles/edit', [
            'role' => $role->load('permissions'),
        ]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        if ($role->is_system) {
            return back()->with('error', 'System roles cannot be modified.');
        }

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $old = $role->only(['label', 'description']);
        $role->update($validated);

        ActivityLog::create([
            'actor_id' => Auth::guard('admin')->id(),
            'actor_type' => 'admin',
            'action' => 'role.updated',
            'subject_type' => Role::class,
            'subject_id' => $role->id,
            'old_values' => $old,
            'new_values' => $validated,
            'metadata' => app('audit.context', []),
            'occurred_at' => now(),
        ]);

        return redirect()->route('admin.rbac.roles.index')
            ->with('success', "Role [{$role->label}] updated.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        if ($role->is_system) {
            return back()->with('error', 'System roles cannot be deleted.');
        }

        $label = $role->label;

        ActivityLog::create([
            'actor_id' => Auth::guard('admin')->id(),
            'actor_type' => 'admin',
            'action' => 'role.deleted',
            'subject_type' => Role::class,
            'subject_id' => $role->id,
            'old_values' => $role->toArray(),
            'metadata' => app('audit.context', []),
            'occurred_at' => now(),
        ]);

        $role->delete();

        return redirect()->route('admin.rbac.roles.index')
            ->with('success', "Role [{$label}] deleted.");
    }

    /**
     * Sync all permissions for a role (replaces existing assignments).
     */
    public function syncPermissions(Request $request, Role $role): RedirectResponse
    {
        $validated = $request->validate([
            'permission_ids' => ['required', 'array'],
            'permission_ids.*' => ['string', 'exists:permissions,id'],
        ]);

        $role->permissions()->sync($validated['permission_ids']);

        ActivityLog::create([
            'actor_id' => Auth::guard('admin')->id(),
            'actor_type' => 'admin',
            'action' => 'role.permissions.synced',
            'subject_type' => Role::class,
            'subject_id' => $role->id,
            'new_values' => ['permission_ids' => $validated['permission_ids']],
            'metadata' => app('audit.context', []),
            'occurred_at' => now(),
        ]);

        return back()->with('success', 'Permissions updated.');
    }

    /**
     * Assign a role to a user.
     */
    public function assignToUser(Request $request, Role $role, User $user): RedirectResponse
    {
        if ($role->guard === 'admin' && ! $user->isAdmin()) {
            return back()->with('error', 'Admin roles can only be assigned to admin accounts.');
        }

        DB::table('user_roles')->insertOrIgnore([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'assigned_at' => now(),
            'assigned_by' => Auth::guard('admin')->id(),
        ]);

        ActivityLog::create([
            'actor_id' => Auth::guard('admin')->id(),
            'actor_type' => 'admin',
            'action' => 'role.assigned',
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'new_values' => ['role' => $role->name],
            'metadata' => app('audit.context', []),
            'occurred_at' => now(),
        ]);

        return back()->with('success', "Role [{$role->label}] assigned to {$user->name}.");
    }

    /**
     * Remove a role from a user.
     */
    public function removeFromUser(Role $role, User $user): RedirectResponse
    {
        $user->roles()->detach($role->id);

        ActivityLog::create([
            'actor_id' => Auth::guard('admin')->id(),
            'actor_type' => 'admin',
            'action' => 'role.removed',
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'old_values' => ['role' => $role->name],
            'metadata' => app('audit.context', []),
            'occurred_at' => now(),
        ]);

        return back()->with('success', "Role [{$role->label}] removed from {$user->name}.");
    }
}
