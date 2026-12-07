<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function mamAdminWithPermissions(array $permissions): User
{
    $admin = User::factory()->admin()->create();
    $role = Role::create([
        'name' => 'mam_'.Str::lower(Str::random(10)),
        'label' => 'Member management test role',
        'guard' => 'admin',
        'is_system' => false,
    ]);

    foreach ($permissions as $name) {
        $permission = Permission::firstOrCreate(
            ['name' => $name],
            ['module' => 'members', 'label' => $name],
        );

        $role->permissions()->attach($permission->id);
    }

    $admin->roles()->attach($role->id, ['assigned_at' => now()]);
    $admin->load('roles.permissions');

    return $admin;
}

it('allows authorized admins to edit member login and profile details', function () {
    $admin = mamAdminWithPermissions(['members.edit']);
    $member = User::factory()->create([
        'type' => 'member',
        'email' => 'old-member@example.test',
        'email_verified_at' => now(),
    ]);
    $member->profile()->create([
        'kyc_status' => 'verified',
        'department' => 'Old Department',
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.members.edit', $member))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/members/edit')
            ->where('member.id', $member->id)
            ->where('member.profile.kyc_status', 'verified'));

    $this->actingAs($admin, 'admin')
        ->put(route('admin.members.update', $member), [
            'first_name' => 'Updated',
            'middle_name' => 'M',
            'last_name' => 'Member',
            'email' => 'updated-member@example.test',
            'ippis_no' => 'M-101',
            'phone' => '08012345678',
            'date_of_birth' => '1990-04-20',
            'gender' => 'female',
            'residential_address' => '12 New Street',
            'department' => 'Finance',
            'position' => 'Officer',
            'cadre' => 'Senior',
            'level' => 'Level 8',
            'grade' => 'Grade II',
            'identification_type' => 'nin',
            'identification_number' => '12345678901',
            'next_of_kin_name' => 'Next Member',
            'next_of_kin_phone' => '08098765432',
        ])
        ->assertRedirect(route('admin.members.show', $member))
        ->assertSessionHasNoErrors();

    expect($member->fresh()->first_name)->toBe('Updated')
        ->and($member->fresh()->email)->toBe('updated-member@example.test')
        ->and($member->fresh()->email_verified_at)->toBeNull()
        ->and($member->fresh()->profile->department)->toBe('Finance')
        ->and($member->fresh()->profile->kyc_status)->toBe('verified')
        ->and($member->fresh()->profile->next_of_kin_name)->toBe('Next Member');
});

it('rejects duplicate member email and IPPIS values without changing the member', function () {
    $admin = mamAdminWithPermissions(['members.edit']);
    $member = User::factory()->create([
        'type' => 'member',
        'email' => 'target@example.test',
        'ippis_no' => 'TARGET-1',
    ]);
    User::factory()->create([
        'type' => 'member',
        'email' => 'taken@example.test',
        'ippis_no' => 'TAKEN-1',
    ]);

    $this->actingAs($admin, 'admin')
        ->put(route('admin.members.update', $member), [
            'first_name' => 'Changed',
            'last_name' => $member->last_name,
            'email' => 'taken@example.test',
            'ippis_no' => 'TAKEN-1',
        ])
        ->assertSessionHasErrors(['email', 'ippis_no']);

    expect($member->fresh()->first_name)->toBe($member->first_name)
        ->and($member->fresh()->email)->toBe('target@example.test');
});

it('suspends and reactivates member login for admins with the suspension permission', function () {
    $admin = mamAdminWithPermissions(['members.suspend']);
    $member = User::factory()->create(['type' => 'member', 'status' => 'active']);

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.members.suspend', $member))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Member login has been suspended.');

    expect($member->fresh()->status)->toBe('suspended');

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.members.reactivate', $member))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Member login has been reactivated.');

    expect($member->fresh()->status)->toBe('active');
});

it('does not suspend members who are not currently active', function () {
    $admin = mamAdminWithPermissions(['members.suspend']);
    $member = User::factory()->pending()->create(['type' => 'member']);

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.members.suspend', $member))
        ->assertSessionHasErrors('member');

    expect($member->fresh()->status)->toBe('pending');
});

it('denies suspension without its permission', function () {
    $admin = mamAdminWithPermissions(['members.view']);
    $member = User::factory()->create(['type' => 'member', 'status' => 'active']);

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.members.suspend', $member))
        ->assertForbidden();
});

it('prevents suspended members from logging in', function () {
    $member = User::factory()->create([
        'type' => 'member',
        'status' => 'suspended',
        'password' => 'member-login-password',
    ]);

    $this->post(route('portal.login.attempt'), [
        'email' => $member->email,
        'password' => 'member-login-password',
    ])
        ->assertSessionHasErrors('email');

    $this->assertGuest('web');
});

it('does not allow member-management routes to change non-member accounts', function () {
    $admin = mamAdminWithPermissions(['members.edit', 'members.suspend']);
    $otherAdmin = User::factory()->admin()->create();

    $this->actingAs($admin, 'admin')
        ->get(route('admin.members.edit', $otherAdmin))
        ->assertNotFound();

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.members.suspend', $otherAdmin))
        ->assertNotFound();
});

it('logs out an already authenticated member after their account is suspended', function () {
    $member = User::factory()->create([
        'type' => 'member',
        'status' => 'suspended',
    ]);

    $this->actingAs($member, 'web')
        ->get(route('portal.dashboard'))
        ->assertRedirect(route('portal.login'))
        ->assertSessionHas('error', 'Your account has been suspended. Please contact the administrator.');

    $this->assertGuest('web');
});
