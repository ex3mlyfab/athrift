<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

it('redirects a flagged member to the portal change screen', function () {
    $member = User::factory()->create(['requires_password_change' => true]);

    $this->actingAs($member)
        ->get(route('portal.dashboard'))
        ->assertRedirect(route('portal.password.change'));

    $this->actingAs($member)
        ->get(route('portal.password.change'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/force-password-change')
            ->where('updateUrl', '/portal/force-password-change')
            ->where('logoutUrl', '/portal/logout'));
});

it('lets a flagged member replace their password and clears the flag', function () {
    $member = User::factory()->create(['requires_password_change' => true]);

    $this->actingAs($member)
        ->post(route('portal.password.change.store'), [
            'password' => 'NewStrongPassw0rd!',
            'password_confirmation' => 'NewStrongPassw0rd!',
        ])
        ->assertRedirect(route('portal.dashboard'));

    $member->refresh();

    expect($member->requires_password_change)->toBeFalse()
        ->and(Hash::check('NewStrongPassw0rd!', $member->password))->toBeTrue();

    $this->actingAs($member)
        ->get(route('portal.dashboard'))
        ->assertOk();
});

it('redirects a flagged admin to the admin change screen instead of a portal route', function () {
    $admin = User::factory()->admin()->create(['requires_password_change' => true]);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.dashboard'))
        ->assertRedirect(route('admin.password.change'));

    $this->actingAs($admin, 'admin')
        ->get(route('admin.password.change'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/force-password-change')
            ->where('updateUrl', '/admin/force-password-change')
            ->where('logoutUrl', '/admin/logout'));
});

it('lets a flagged admin replace their password and clears the flag', function () {
    $admin = User::factory()->admin()->create(['requires_password_change' => true]);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.password.change.store'), [
            'password' => 'NewStrongPassw0rd!',
            'password_confirmation' => 'NewStrongPassw0rd!',
        ])
        ->assertRedirect(route('admin.dashboard'));

    $admin->refresh();

    expect($admin->requires_password_change)->toBeFalse()
        ->and(Hash::check('NewStrongPassw0rd!', $admin->password))->toBeTrue();
});

it('rejects a mismatched confirmation and keeps the flag set', function () {
    $member = User::factory()->create(['requires_password_change' => true]);

    $this->actingAs($member)
        ->post(route('portal.password.change.store'), [
            'password' => 'NewStrongPassw0rd!',
            'password_confirmation' => 'SomethingElse!',
        ])
        ->assertSessionHasErrors('password');

    expect($member->refresh()->requires_password_change)->toBeTrue();
});

it('keeps logout reachable while a password change is outstanding', function () {
    $member = User::factory()->create(['requires_password_change' => true]);
    $admin = User::factory()->admin()->create(['requires_password_change' => true]);

    $this->actingAs($member)
        ->post(route('portal.logout'))
        ->assertRedirect(route('portal.login'));

    $this->actingAs($admin, 'admin')
        ->post(route('admin.logout'))
        ->assertRedirect(route('admin.login'));
});

it('does not force a change during an impersonation session', function () {
    $member = User::factory()->create(['requires_password_change' => true]);

    $this->withSession([
        'impersonator_id' => 1,
        'impersonation_started_at' => now()->toIso8601String(),
    ])
        ->actingAs($member)
        ->get(route('portal.dashboard'))
        ->assertOk();
});
