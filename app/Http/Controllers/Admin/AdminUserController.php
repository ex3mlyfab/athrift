<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdminUserRequest;
use App\Http\Requests\Admin\UpdateAdminUserRequest;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use App\Services\AdminRoleAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class AdminUserController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive,pending,suspended'],
        ]);

        $users = User::query()
            ->where('type', 'admin')
            ->with('roles:id,name,label')
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('first_name', 'like', "%{$search}%")
                        ->orWhere('middle_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status): Builder => $query->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $user): array => $this->userPayload($user));

        return Inertia::render('admin/users/index', [
            'users' => $users,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? '',
            ],
            'summary' => [
                'total' => User::query()->where('type', 'admin')->count(),
                'active' => User::query()->where('type', 'admin')->where('status', 'active')->count(),
                'suspended' => User::query()->where('type', 'admin')->where('status', 'suspended')->count(),
            ],
        ]);
    }

    public function create(AdminRoleAccessService $roleAccess): Response
    {
        return Inertia::render('admin/users/create', [
            'roles' => $this->availableRoles($roleAccess),
        ]);
    }

    public function store(StoreAdminUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $roleIds = $validated['role_ids'];
        unset($validated['role_ids']);

        $user = DB::transaction(function () use ($validated, $roleIds): User {
            $user = User::create([
                ...$validated,
                'type' => 'admin',
                'status' => 'active',
                'requires_password_change' => true,
            ]);

            $this->syncAdminRoles($user, $roleIds);
            $user->load('roles:id,name,label');

            $this->recordActivity('admin_user.created', $user, null, $this->auditValues($user));

            return $user;
        });

        return redirect()->route('admin.users.show', $user)
            ->with('success', 'Admin account created. They will be asked to change their password at first sign-in.');
    }

    public function show(User $user): Response
    {
        $this->ensureAdminAccount($user);
        $user->load('roles:id,name,label');

        return Inertia::render('admin/users/show', [
            'user' => $this->userPayload($user, includeTimestamps: true),
        ]);
    }

    public function edit(User $user, AdminRoleAccessService $roleAccess): Response
    {
        $this->ensureMutableAdminAccount($user);
        $user->load('roles:id,name,label');

        return Inertia::render('admin/users/edit', [
            'user' => $this->userPayload($user),
            'roles' => $this->availableRoles($roleAccess, $user),
        ]);
    }

    public function update(UpdateAdminUserRequest $request, User $user): RedirectResponse
    {
        $this->ensureMutableAdminAccount($user);

        $validated = $request->validated();
        $roleIds = $validated['role_ids'];
        unset($validated['role_ids']);

        if ($user->is(Auth::guard('admin')->user()) && $validated['status'] !== 'active') {
            return back()->with('error', 'You cannot deactivate your own admin account.');
        }

        if (blank($validated['password'] ?? null)) {
            unset($validated['password']);
        } else {
            $validated['requires_password_change'] = true;
        }

        DB::transaction(function () use ($user, $validated, $roleIds): void {
            $oldValues = $this->auditValues($user->load('roles:id,name,label'));

            $user->update($validated);
            $this->syncAdminRoles($user, $roleIds);
            $user->load('roles:id,name,label');

            $this->recordActivity('admin_user.updated', $user, $oldValues, $this->auditValues($user));
        });

        return redirect()->route('admin.users.show', $user)
            ->with('success', 'Admin account updated.');
    }

    public function destroy(User $user): RedirectResponse
    {
        $this->ensureAdminAccount($user);

        if ($user->is(Auth::guard('admin')->user())) {
            return back()->with('error', 'You cannot delete your own admin account.');
        }

        if ($this->isSuperAdmin($user)) {
            return back()->with('error', 'The Super Administrator account cannot be deleted here.');
        }

        DB::transaction(function () use ($user): void {
            $user->load('roles:id,name,label');
            $this->recordActivity('admin_user.deleted', $user, $this->auditValues($user), null);
            $user->delete();
        });

        return redirect()->route('admin.users.index')
            ->with('success', 'Admin account deleted.');
    }

    /**
     * @return list<array{id: string, name: string, label: string, description: string|null, can_assign: bool}>
     */
    private function availableRoles(AdminRoleAccessService $roleAccess, ?User $user = null): array
    {
        $actor = Auth::guard('admin')->user();
        abort_unless($actor instanceof User, 403);

        $roles = $roleAccess->assignableRoles($actor)
            ->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'label' => $role->label,
                'description' => $role->description,
                'can_assign' => true,
            ])
            ->all();

        if ($user === null) {
            return $roles;
        }

        $assignableIds = collect($roles)->pluck('id');
        $existingRoles = $user->roles()
            ->where('guard', 'admin')
            ->where('name', '!=', 'super_admin')
            ->orderBy('label')
            ->get(['roles.id', 'roles.name', 'roles.label', 'roles.description'])
            ->reject(fn (Role $role): bool => $assignableIds->contains($role->id))
            ->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'label' => $role->label,
                'description' => $role->description,
                'can_assign' => false,
            ]);

        return [...$roles, ...$existingRoles->all()];
    }

    /**
     * @param  list<string>  $roleIds
     */
    private function syncAdminRoles(User $user, array $roleIds): void
    {
        $currentAdminRoleIds = $user->roles()
            ->where('guard', 'admin')
            ->pluck('roles.id')
            ->all();
        $selectedRoleIds = array_values(array_unique($roleIds));
        $roleAssignments = collect($selectedRoleIds)
            ->mapWithKeys(fn (string $roleId): array => [
                $roleId => [
                    'assigned_at' => now(),
                    'assigned_by' => Auth::guard('admin')->id(),
                ],
            ])
            ->all();

        $user->roles()->syncWithoutDetaching($roleAssignments);
        $user->roles()->detach(array_diff($currentAdminRoleIds, $selectedRoleIds));
    }

    private function ensureAdminAccount(User $user): void
    {
        abort_unless($user->isAdmin(), 404);
    }

    private function ensureMutableAdminAccount(User $user): void
    {
        $this->ensureAdminAccount($user);
        abort_if($this->isSuperAdmin($user), 403, 'The Super Administrator account cannot be modified here.');
    }

    private function isSuperAdmin(User $user): bool
    {
        $user->loadMissing('roles:id,name,label');

        return $user->roles->contains('name', 'super_admin');
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user, bool $includeTimestamps = false): array
    {
        $payload = [
            'id' => $user->id,
            'name' => $user->name,
            'first_name' => $user->first_name,
            'middle_name' => $user->middle_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => $user->status,
            'requires_password_change' => (bool) $user->requires_password_change,
            'is_protected' => $this->isSuperAdmin($user),
            'roles' => $user->roles->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'label' => $role->label,
            ])->values()->all(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
        ];

        if ($includeTimestamps) {
            $payload['created_at'] = $user->created_at?->toIso8601String();
            $payload['updated_at'] = $user->updated_at?->toIso8601String();
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function auditValues(User $user): array
    {
        return [
            'first_name' => $user->first_name,
            'middle_name' => $user->middle_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => $user->status,
            'roles' => $user->roles->pluck('name')->all(),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function recordActivity(string $action, User $user, ?array $oldValues, ?array $newValues): void
    {
        ActivityLog::create([
            'actor_id' => Auth::guard('admin')->id(),
            'actor_type' => 'admin',
            'action' => $action,
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'metadata' => app('audit.context', []),
            'occurred_at' => now(),
        ]);
    }
}
