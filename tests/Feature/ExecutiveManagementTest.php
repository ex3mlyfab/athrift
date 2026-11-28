<?php

declare(strict_types=1);

use App\Models\Executive;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function executiveAdminWith(array $permissions): User
{
    $admin = User::factory()->admin()->create();

    $role = Role::create([
        'name' => 'exec_'.Str::lower(Str::random(10)),
        'label' => 'Executive test role',
        'guard' => 'admin',
        'is_system' => false,
    ]);

    foreach ($permissions as $name) {
        $permission = Permission::firstOrCreate(
            ['name' => $name],
            ['module' => Str::before($name, '.'), 'label' => $name],
        );

        $role->permissions()->syncWithoutDetaching([$permission->id]);
    }

    $admin->roles()->attach($role->id, ['assigned_at' => now()]);
    $admin->load('roles.permissions');

    return $admin;
}

it('creates an executive record for a member', function () {
    $admin = executiveAdminWith(['executives.view', 'executives.manage']);
    $member = User::factory()->create(['type' => 'member']);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.executives.store'), [
            'user_id' => $member->id,
            'post' => 'President',
            'term_start_date' => today()->subMonth()->toDateString(),
            'term_end_date' => today()->addYear()->toDateString(),
        ])
        ->assertSessionHasNoErrors();

    $executive = Executive::where('user_id', $member->id)->sole();

    expect($executive->post)->toBe('President')
        ->and($executive->status)->toBe(Executive::STATUS_ACTIVE)
        ->and($member->fresh()->isCurrentExecutive())->toBeTrue();
});

it('rejects executive posts for non-member accounts', function () {
    $admin = executiveAdminWith(['executives.view', 'executives.manage']);
    $otherAdmin = User::factory()->admin()->create();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.executives.store'), [
            'user_id' => $otherAdmin->id,
            'post' => 'Treasurer',
            'term_start_date' => today()->toDateString(),
        ])
        ->assertSessionHasErrors(['error']);

    expect(Executive::count())->toBe(0);
});

it('validates term dates and requires a post', function () {
    $admin = executiveAdminWith(['executives.view', 'executives.manage']);
    $member = User::factory()->create(['type' => 'member']);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.executives.store'), [
            'user_id' => $member->id,
            'post' => '',
            'term_start_date' => today()->toDateString(),
            'term_end_date' => today()->subDay()->toDateString(),
        ])
        ->assertSessionHasErrors(['post', 'term_end_date']);
});

it('allows only one active post per member but keeps finished history', function () {
    $admin = executiveAdminWith(['executives.view', 'executives.manage']);
    $member = User::factory()->create(['type' => 'member']);

    Executive::factory()->create([
        'user_id' => $member->id,
        'post' => 'Secretary',
        'status' => Executive::STATUS_ACTIVE,
        'term_start_date' => today()->subMonths(6),
        'term_end_date' => today()->addMonths(6),
    ]);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.executives.store'), [
            'user_id' => $member->id,
            'post' => 'President',
            'term_start_date' => today()->toDateString(),
        ])
        ->assertSessionHasErrors(['error']);

    Executive::factory()->finished()->create([
        'user_id' => $member->id,
        'post' => 'Auditor',
        'term_start_date' => today()->subYears(3),
        'term_end_date' => today()->subYears(2),
    ]);

    expect(Executive::where('user_id', $member->id)->count())->toBe(2)
        ->and(Executive::where('user_id', $member->id)->where('status', Executive::STATUS_ACTIVE)->count())->toBe(1);
});

it('ends a term today and finishes it', function () {
    $admin = executiveAdminWith(['executives.view', 'executives.manage']);
    $executive = Executive::factory()->openEnded()->create([
        'term_start_date' => today()->subMonths(3),
    ]);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.executives.end-term', $executive))
        ->assertSessionHasNoErrors();

    $executive->refresh();

    expect($executive->status)->toBe(Executive::STATUS_FINISHED)
        ->and($executive->term_end_date?->toDateString())->toBe(today()->toDateString())
        ->and($executive->user->fresh()->isCurrentExecutive())->toBeFalse();
});

it('treats a term ending today as current and tomorrow as expired', function () {
    $memberEndingToday = User::factory()->create(['type' => 'member']);
    Executive::factory()->create([
        'user_id' => $memberEndingToday->id,
        'status' => Executive::STATUS_ACTIVE,
        'term_start_date' => today()->subMonth(),
        'term_end_date' => today(),
    ]);

    $expiredMember = User::factory()->create(['type' => 'member']);
    $expired = Executive::factory()->create([
        'user_id' => $expiredMember->id,
        'status' => Executive::STATUS_ACTIVE,
        'term_start_date' => today()->subMonths(2),
        'term_end_date' => today()->subDay(),
    ]);

    expect($memberEndingToday->fresh()->isCurrentExecutive())->toBeTrue()
        ->and($expiredMember->fresh()->isCurrentExecutive())->toBeFalse();

    $this->artisan('executives:sync-status')->assertExitCode(0);

    expect($expired->fresh()->status)->toBe(Executive::STATUS_FINISHED);

    $this->artisan('executives:sync-status')->assertExitCode(0);

    expect($expired->fresh()->status)->toBe(Executive::STATUS_FINISHED);
});

it('exposes the executive index to viewers only', function () {
    $viewer = executiveAdminWith(['executives.view']);

    $this->actingAs($viewer, 'admin')
        ->get(route('admin.executives.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/executives/index')
            ->has('executives.data')
            ->has('summary.active')
            ->has('members')
        );

    $this->actingAs($viewer, 'admin')
        ->post(route('admin.executives.store'), [])
        ->assertForbidden();
});

it('blocks unauthenticated admins and members from the registry', function () {
    $this->get(route('admin.executives.index'))->assertRedirect(route('admin.login'));

    $member = User::factory()->create(['type' => 'member']);

    $this->actingAs($member, 'web')
        ->get(route('admin.executives.index'))
        ->assertRedirect(route('admin.login'));
});
