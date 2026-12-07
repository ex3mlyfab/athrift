<?php

use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

function createAdminManagerForUserManagementTests(): User
{
    $admin = User::factory()->admin()->create();
    $permission = Permission::firstOrCreate(
        ['name' => 'users.admins.manage'],
        ['module' => 'users', 'label' => 'Manage Admin Accounts'],
    );
    $role = Role::create([
        'name' => 'user_manager_'.Str::lower(Str::random(8)),
        'label' => 'User Manager',
        'guard' => 'admin',
        'is_system' => false,
    ]);

    $role->permissions()->attach($permission->id);
    $admin->roles()->attach($role->id, [
        'assigned_at' => now(),
        'assigned_by' => $admin->id,
    ]);

    return $admin;
}

function createAdminRoleForUserManagementTests(string $name): Role
{
    return Role::create([
        'name' => $name.'_'.Str::lower(Str::random(8)),
        'label' => Str::headline($name),
        'guard' => 'admin',
        'is_system' => false,
    ]);
}

it('requires the admin account management permission', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'admin')
        ->get(route('admin.users.index'))
        ->assertForbidden();
});

it('lists administrator accounts without including member accounts', function () {
    $manager = createAdminManagerForUserManagementTests();
    $admin = User::factory()->admin()->create(['email' => 'listed.admin@example.test']);
    $member = User::factory()->create(['email' => 'not-an-admin@example.test']);

    $response = $this->actingAs($manager, 'admin')
        ->get(route('admin.users.index'));

    $response->assertOk()
        ->assertSee($admin->email)
        ->assertDontSee($member->email)
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/users/index')
            ->has('users.data', 2)
            ->where('summary.total', 2)
            ->missing('users.data.2')
            ->missing('users.data.0.password')
            ->missing('users.data.0.last_login_ip'));

    expect($member->type)->toBe('member');
});

it('creates an admin account with a forced password change and selected admin role', function () {
    $manager = createAdminManagerForUserManagementTests();
    $role = createAdminRoleForUserManagementTests('operations');

    $response = $this->actingAs($manager, 'admin')
        ->post(route('admin.users.store'), [
            'first_name' => 'Avery',
            'middle_name' => 'Quinn',
            'last_name' => 'Stone',
            'email' => 'avery.stone@example.test',
            'phone' => '+1 555 0100',
            'password' => 'TemporaryPass123!',
            'password_confirmation' => 'TemporaryPass123!',
            'role_ids' => [$role->id],
        ]);

    $user = User::query()->where('email', 'avery.stone@example.test')->firstOrFail();

    $response->assertRedirect(route('admin.users.show', $user));
    expect($user->type)->toBe('admin')
        ->and($user->status)->toBe('active')
        ->and($user->requires_password_change)->toBeTrue()
        ->and(Hash::check('TemporaryPass123!', $user->password))->toBeTrue()
        ->and($user->roles->modelKeys())->toBe([$role->id]);

    $activity = ActivityLog::query()
        ->where('action', 'admin_user.created')
        ->where('subject_id', $user->id)
        ->firstOrFail();

    expect($activity->new_values)->not->toHaveKey('password');
});

it('updates an admin account, its role assignments, and an optional password', function () {
    $manager = createAdminManagerForUserManagementTests();
    $admin = User::factory()->admin()->create();
    $oldRole = createAdminRoleForUserManagementTests('old_role');
    $newRole = createAdminRoleForUserManagementTests('new_role');
    $admin->roles()->attach($oldRole->id, ['assigned_at' => now()]);

    $response = $this->actingAs($manager, 'admin')
        ->put(route('admin.users.update', $admin), [
            'first_name' => 'Updated',
            'middle_name' => '',
            'last_name' => 'Administrator',
            'email' => $admin->email,
            'phone' => '',
            'status' => 'suspended',
            'password' => 'ReplacementPass123!',
            'password_confirmation' => 'ReplacementPass123!',
            'role_ids' => [$newRole->id],
        ]);

    $response->assertRedirect(route('admin.users.show', $admin));
    $admin->refresh();

    expect($admin->first_name)->toBe('Updated')
        ->and($admin->status)->toBe('suspended')
        ->and($admin->requires_password_change)->toBeTrue()
        ->and(Hash::check('ReplacementPass123!', $admin->password))->toBeTrue()
        ->and($admin->roles()->whereKey($newRole->id)->exists())->toBeTrue()
        ->and($admin->roles()->whereKey($oldRole->id)->exists())->toBeFalse();
});

it('does not allow member records or super administrators to be edited or deleted', function () {
    $manager = createAdminManagerForUserManagementTests();
    $member = User::factory()->create();
    $superAdminRole = Role::create([
        'name' => 'super_admin',
        'label' => 'Super Administrator',
        'guard' => 'admin',
        'is_system' => true,
    ]);
    $superAdmin = User::factory()->admin()->create();
    $superAdmin->roles()->attach($superAdminRole->id, ['assigned_at' => now()]);

    $this->actingAs($manager, 'admin')
        ->get(route('admin.users.show', $member))
        ->assertNotFound();

    $this->actingAs($manager, 'admin')
        ->get(route('admin.users.edit', $superAdmin))
        ->assertForbidden();

    $this->actingAs($manager, 'admin')
        ->delete(route('admin.users.destroy', $superAdmin))
        ->assertSessionHas('error');

    expect($superAdmin->fresh())->not->toBeNull();
});

it('rejects protected or over-privileged roles during account creation', function () {
    $manager = createAdminManagerForUserManagementTests();
    $superAdminRole = Role::create([
        'name' => 'super_admin',
        'label' => 'Super Administrator',
        'guard' => 'admin',
        'is_system' => true,
    ]);
    $reportPermission = Permission::firstOrCreate(
        ['name' => 'reports.view'],
        ['module' => 'reports', 'label' => 'View reports'],
    );
    $reportRole = createAdminRoleForUserManagementTests('report_viewer');
    $reportRole->permissions()->attach($reportPermission->id);

    $this->actingAs($manager, 'admin')
        ->from(route('admin.users.create'))
        ->post(route('admin.users.store'), [
            'first_name' => 'Restricted',
            'last_name' => 'Account',
            'email' => 'restricted@example.test',
            'password' => 'TemporaryPass123!',
            'password_confirmation' => 'TemporaryPass123!',
            'role_ids' => [$superAdminRole->id, $reportRole->id],
        ])
        ->assertSessionHasErrors(['role_ids.0', 'role_ids.1']);

    expect(User::query()->where('email', 'restricted@example.test')->exists())->toBeFalse();
});

it('soft deletes other admin accounts but prevents self deletion', function () {
    $manager = createAdminManagerForUserManagementTests();
    $admin = User::factory()->admin()->create();
    $managerRole = $manager->roles()->firstOrFail();
    $this->actingAs($manager, 'admin');

    $this->delete(route('admin.users.destroy', $admin))
        ->assertRedirect(route('admin.users.index'));

    $this->assertSoftDeleted('users', ['id' => $admin->id]);

    $this->from(route('admin.users.show', $manager))
        ->put(route('admin.users.update', $manager), [
            'first_name' => $manager->first_name,
            'middle_name' => $manager->middle_name,
            'last_name' => $manager->last_name,
            'email' => $manager->email,
            'phone' => $manager->phone,
            'status' => 'suspended',
            'password' => null,
            'password_confirmation' => null,
            'role_ids' => [$managerRole->id],
        ])
        ->assertRedirect(route('admin.users.show', $manager))
        ->assertSessionHas('error');

    $this->from(route('admin.users.show', $manager))
        ->delete(route('admin.users.destroy', $manager))
        ->assertRedirect(route('admin.users.show', $manager))
        ->assertSessionHas('error');

    expect($manager->fresh()->status)->toBe('active');
});
