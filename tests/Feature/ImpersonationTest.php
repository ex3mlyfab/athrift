<?php

declare(strict_types=1);

use App\Http\Middleware\BlockDuringImpersonation;
use App\Models\ActivityLog;
use App\Models\ImpersonationLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Create an admin holding the members.impersonate capability.
 */
function sec04Impersonator(): User
{
    $admin = User::factory()->admin()->create();

    $role = Role::create([
        'name' => 'sec04_'.Str::lower(Str::random(10)),
        'label' => 'SEC-04 test role',
        'guard' => 'admin',
        'is_system' => false,
    ]);

    $permission = Permission::firstOrCreate(
        ['name' => 'members.impersonate'],
        ['module' => 'members', 'label' => 'Impersonate Members'],
    );

    $role->permissions()->syncWithoutDetaching([$permission->id]);
    $admin->roles()->attach($role->id, ['assigned_at' => now()]);
    $admin->load('roles.permissions');

    return $admin;
}

it('requires a reason and the admin password before impersonating', function () {
    $admin = sec04Impersonator();
    $member = User::factory()->create();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.impersonate.start', $member))
        ->assertSessionHasErrors(['reason', 'password']);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.impersonate.start', $member), [
            'reason' => 'Support call #42',
            'password' => 'wrong-password',
        ])
        ->assertSessionHasErrors('password');

    expect(ImpersonationLog::count())->toBe(0)
        ->and(session('impersonator_id'))->toBeNull();

    $this->assertGuest('web');
});

it('starts an auditable impersonation session with a reason', function () {
    $admin = sec04Impersonator();
    $member = User::factory()->create();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.impersonate.start', $member), [
            'reason' => 'Support call #42',
            'password' => 'password',
        ])
        ->assertRedirect(route('portal.dashboard'));

    $this->assertAuthenticatedAs($member, 'web');

    $this->assertSame($admin->id, session(BlockDuringImpersonation::ADMIN_ID_KEY));
    $this->assertNotNull(session(BlockDuringImpersonation::STARTED_AT_KEY));
    $this->assertNotNull(session(BlockDuringImpersonation::LOG_ID_KEY));

    $log = ImpersonationLog::sole();

    expect($log->admin_id)->toBe($admin->id)
        ->and($log->impersonated_user_id)->toBe($member->id)
        ->and($log->reason)->toBe('Support call #42')
        ->and($log->ended_at)->toBeNull();

    $activity = ActivityLog::where('action', 'member.impersonation.started')->sole();

    expect($activity->actor_id)->toBe($admin->id)
        ->and($activity->subject_id)->toBe($member->id)
        ->and($activity->new_values['reason'])->toBe('Support call #42');
});

it('blocks the admin area during an impersonation session', function () {
    $admin = sec04Impersonator();
    $member = User::factory()->create();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.impersonate.start', $member), [
            'reason' => 'Support call #42',
            'password' => 'password',
        ]);

    $this->get(route('admin.dashboard'))
        ->assertForbidden();

    $this->get(route('admin.members.index'))
        ->assertForbidden();

    $this->post(route('admin.impersonate.start', User::factory()->create()), [
        'reason' => 'Second session',
        'password' => 'password',
    ])->assertForbidden();
});

it('restores the admin exactly once when the session is stopped', function () {
    $admin = sec04Impersonator();
    $member = User::factory()->create();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.impersonate.start', $member), [
            'reason' => 'Support call #42',
            'password' => 'password',
        ]);

    $this->delete(route('admin.impersonate.stop'))
        ->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertGuest('web');

    $this->assertNull(session(BlockDuringImpersonation::ADMIN_ID_KEY));
    $this->assertNull(session(BlockDuringImpersonation::LOG_ID_KEY));

    expect(ImpersonationLog::sole()->ended_at)->not->toBeNull();

    ActivityLog::where('action', 'member.impersonation.ended')->sole();

    $this->delete(route('admin.impersonate.stop'))
        ->assertRedirect(route('admin.dashboard'));

    expect(ActivityLog::where('action', 'member.impersonation.ended')->count())->toBe(1);
});

it('lets the member exit the impersonation session from the portal', function () {
    $admin = sec04Impersonator();
    $member = User::factory()->create();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.impersonate.start', $member), [
            'reason' => 'Support call #42',
            'password' => 'password',
        ]);

    $this->post(route('portal.impersonation.stop'))
        ->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertGuest('web');

    ActivityLog::where('action', 'member.impersonation.ended')
        ->where('new_values->ended_by', 'member-exit')
        ->sole();
});

it('forbids the portal stop route when nobody is impersonating', function () {
    $member = User::factory()->create();

    $this->actingAs($member)
        ->post(route('portal.impersonation.stop'))
        ->assertForbidden();
});

it('expires an impersonation session after the TTL and restores the admin', function () {
    $admin = sec04Impersonator();
    $member = User::factory()->create();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.impersonate.start', $member), [
            'reason' => 'Support call #42',
            'password' => 'password',
        ]);

    $this->travel(BlockDuringImpersonation::TTL_MINUTES + 1)->minutes();

    $this->get(route('portal.dashboard'))
        ->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertGuest('web');

    $this->assertNull(session(BlockDuringImpersonation::ADMIN_ID_KEY));

    expect(ImpersonationLog::sole()->ended_at)->not->toBeNull();

    ActivityLog::where('action', 'member.impersonation.expired')->sole();
});

it('shares the impersonation banner context with the portal', function () {
    $admin = sec04Impersonator();
    $member = User::factory()->create();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.impersonate.start', $member), [
            'reason' => 'Support call #42',
            'password' => 'password',
        ]);

    $this->actingAs($member);

    $this->get(route('portal.dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('impersonating.admin_name', $admin->name)
            ->where('impersonating.admin_email', $admin->email)
            ->where('impersonating.stop_url', '/portal/impersonation/stop')
            ->whereNot('impersonating.expires_at', null));
});
