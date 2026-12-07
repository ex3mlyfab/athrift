<?php

declare(strict_types=1);

use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

/**
 * @param  list<string>  $permissions
 */
function auditLogTestAdmin(array $permissions): User
{
    $admin = User::factory()->admin()->create();
    $role = Role::create([
        'name' => 'audit_test_'.Str::lower(Str::random(10)),
        'label' => 'Audit test role',
        'guard' => 'admin',
        'is_system' => false,
    ]);

    foreach ($permissions as $name) {
        $permission = Permission::firstOrCreate(
            ['name' => $name],
            ['module' => 'audit', 'label' => $name],
        );

        $role->permissions()->syncWithoutDetaching([$permission->id]);
    }

    $admin->roles()->attach($role->id, ['assigned_at' => now()]);
    $admin->load('roles.permissions');

    return $admin;
}

it('lists audit events with actor, module, and date filters for authorized admins', function () {
    $admin = auditLogTestAdmin(['audit.view']);
    $actor = User::factory()->admin()->create([
        'first_name' => 'Tola',
        'last_name' => 'Adebayo',
    ]);

    ActivityLog::create([
        'actor_id' => $actor->id,
        'actor_type' => 'admin',
        'action' => 'loan.approved',
        'subject_type' => 'App\\Models\\Loan',
        'subject_id' => (string) Str::ulid(),
        'old_values' => ['status' => 'pending'],
        'new_values' => ['status' => 'approved'],
        'metadata' => ['request_id' => (string) Str::ulid()],
        'occurred_at' => now()->subDay(),
    ]);

    ActivityLog::create([
        'actor_id' => $actor->id,
        'actor_type' => 'admin',
        'action' => 'savings.deposited',
        'occurred_at' => now()->subDay(),
    ]);

    $response = $this->actingAs($admin, 'admin')
        ->get(route('admin.audit.index', [
            'module' => 'loan',
            'actor_type' => 'admin',
            'search' => 'Tola',
            'from' => now()->subDays(2)->toDateString(),
            'to' => now()->toDateString(),
        ]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('admin/audit/index')
        ->where('filters.module', 'loan')
        ->where('filters.actor_type', 'admin')
        ->where('logs.total', 1)
        ->has('logs.data', 1)
        ->where('logs.data.0.action', 'loan.approved')
        ->where('logs.data.0.actor_name', 'Tola Adebayo')
        ->where('logs.data.0.old_values.status', 'pending')
        ->where('logs.data.0.new_values.status', 'approved')
        ->where('canExport', false));
});

it('denies audit access without view permission and requires both permissions to export', function () {
    $reportsAdmin = auditLogTestAdmin(['reports.view']);

    $this->actingAs($reportsAdmin, 'admin')
        ->get(route('admin.audit.index'))
        ->assertForbidden();

    $exportOnlyAdmin = auditLogTestAdmin(['audit.export']);

    $this->actingAs($exportOnlyAdmin, 'admin')
        ->get(route('admin.audit.export'))
        ->assertForbidden();

    $viewOnlyAdmin = auditLogTestAdmin(['audit.view']);

    $this->actingAs($viewOnlyAdmin, 'admin')
        ->get(route('admin.audit.export'))
        ->assertForbidden();
});

it('exports filtered events as CSV only to admins with view and export permissions', function () {
    $admin = auditLogTestAdmin(['audit.view', 'audit.export']);
    $actor = User::factory()->admin()->create([
        'first_name' => 'Amaka',
        'last_name' => 'Okoro',
    ]);

    ActivityLog::create([
        'actor_id' => $actor->id,
        'actor_type' => 'admin',
        'action' => 'loan.approved',
        'old_values' => ['status' => 'pending'],
        'new_values' => ['status' => 'approved'],
        'occurred_at' => now(),
    ]);

    ActivityLog::create([
        'actor_type' => 'system',
        'action' => 'savings.deposited',
        'occurred_at' => now(),
    ]);

    $formulaActor = User::factory()->admin()->create([
        'first_name' => '=1+1',
        'last_name' => 'Spreadsheet',
    ]);

    ActivityLog::create([
        'actor_id' => $formulaActor->id,
        'actor_type' => 'admin',
        'action' => 'loan.created',
        'occurred_at' => now(),
    ]);

    $response = $this->actingAs($admin, 'admin')
        ->get(route('admin.audit.export', ['module' => 'loan']));

    $response->assertSuccessful();
    $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

    expect($response->streamedContent())
        ->toContain('loan.approved')
        ->toContain('Amaka Okoro')
        ->toContain("'=1+1 Spreadsheet")
        ->toContain('pending')
        ->not->toContain('savings.deposited');
});

it('does not expose dashboard activity to admins without audit view permission', function () {
    $admin = auditLogTestAdmin(['reports.view']);

    ActivityLog::create([
        'actor_type' => 'system',
        'action' => 'loan.approved',
        'occurred_at' => now(),
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canViewAudit', false)
            ->where('metrics.recent_activity', []));
});

it('validates audit filter values', function () {
    $admin = auditLogTestAdmin(['audit.view']);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.audit.index', [
            'module' => 'loan%_',
            'from' => now()->toDateString(),
            'to' => now()->subDay()->toDateString(),
        ]))
        ->assertSessionHasErrors(['module', 'to']);
});
