<?php

declare(strict_types=1);

use App\Models\Invoice;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Create an admin holding exactly the given permissions via a throwaway role.
 *
 * @param  list<string>  $permissions
 */
function sec01AdminWithPermissions(array $permissions): User
{
    $admin = User::factory()->admin()->create();

    $role = Role::create([
        'name' => 'sec01_'.Str::lower(Str::random(10)),
        'label' => 'SEC-01 test role',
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

it('denies the admin dashboard without reports.view', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'admin')
        ->get(route('admin.dashboard'))
        ->assertForbidden();
});

it('allows the admin dashboard with reports.view', function () {
    $admin = sec01AdminWithPermissions(['reports.view']);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.dashboard'))
        ->assertOk();
});

dataset('admin get route capabilities', [
    'members index' => ['admin.members.index', 'members.view'],
    'settings' => ['admin.settings.edit', 'settings.view'],
    'rbac roles' => ['admin.rbac.roles.index', 'rbac.roles.manage'],
    'rbac permissions' => ['admin.rbac.permissions.index', 'rbac.permissions.view'],
    'accounting dashboard' => ['admin.accounting.dashboard', 'accounting.dashboard.view'],
    'accounting journals' => ['admin.accounting.journals.index', 'accounting.journals.view'],
    'accounting bills' => ['admin.accounting.bills.index', 'accounting.bills.view'],
    'accounting suppliers' => ['admin.accounting.suppliers.index', 'accounting.suppliers.manage'],
    'accounting accounts' => ['admin.accounting.accounts.index', 'accounting.accounts.manage'],
    'accounting vouchers' => ['admin.accounting.vouchers.index', 'accounting.vouchers.manage'],
    'accounting ledger' => ['admin.accounting.ledger.index', 'accounting.ledger.view'],
    'accounting petty cash' => ['admin.accounting.petty-cash.index', 'accounting.petty-cash.view'],
    'reports index' => ['admin.reports.index', 'reports.view'],
    'trial balance' => ['admin.reports.trial-balance', 'reports.financial'],
    'income statement' => ['admin.reports.income-statement', 'reports.financial'],
    'balance sheet' => ['admin.reports.balance-sheet', 'reports.financial'],
    'commerce sales' => ['admin.commerce.sales', 'commerce.sales.view'],
    'commerce pos' => ['admin.commerce.pos', 'commerce.sales.process'],
    'commerce inventory' => ['admin.commerce.inventory', 'commerce.inventory.manage'],
    'savings' => ['admin.savings.index', 'savings.plans.view'],
    'loans' => ['admin.loans.index', 'loans.view'],
    'tsca uploads' => ['admin.uploads.tsca.index', 'uploads.tsca.manage'],
    'tscc uploads' => ['admin.uploads.tscc.index', 'uploads.tscc.manage'],
    'commerce orders' => ['admin.commerce.orders.index', 'commerce.orders.view'],
    'commerce returns' => ['admin.commerce.returns.index', 'commerce.returns.manage'],
    'commerce reports' => ['admin.commerce.reports.index', 'reports.view'],
    'commerce grn' => ['admin.commerce.grn.index', 'commerce.inventory.manage'],
    'commerce catalog products' => ['admin.commerce.catalog.products', 'commerce.catalog.manage'],
    'trial balance export' => ['admin.reports.trial-balance.export', 'reports.export'],
]);

it('enforces the capability boundary on admin get routes', function (string $routeName, string $permission) {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);

    $denied = User::factory()->admin()->create();

    $this->actingAs($denied, 'admin')
        ->get(route($routeName))
        ->assertForbidden();

    $allowed = sec01AdminWithPermissions([$permission]);

    $this->actingAs($allowed, 'admin')
        ->get(route($routeName))
        ->assertOk();
})->with('admin get route capabilities');

it('renders the restored rbac and bill detail pages for authorised admins', function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);

    $admin = sec01AdminWithPermissions(['rbac.permissions.view', 'rbac.roles.manage', 'accounting.bills.view']);

    $role = Role::create([
        'name' => 'ops02_'.Str::lower(Str::random(8)),
        'label' => 'Ops test role',
        'guard' => 'admin',
        'description' => 'Used to render the edit screen.',
        'is_system' => false,
    ]);

    $bill = Invoice::create([
        'reference' => 'BILL-QA-01',
        'supplier_id' => Supplier::create(['name' => 'QA Vendor'])->id,
        'issue_date' => today(),
        'due_date' => today()->addWeek(),
        'amount' => 1200,
        'purpose' => 'expense.admin',
        'currency' => 'NGN',
        'status' => 'sent',
    ]);

    $this->actingAs($admin, 'admin')->get(route('admin.rbac.permissions.index'))->assertOk();
    $this->actingAs($admin, 'admin')->get(route('admin.rbac.roles.create'))->assertOk();
    $this->actingAs($admin, 'admin')->get(route('admin.rbac.roles.edit', $role))->assertOk();
    $this->actingAs($admin, 'admin')->get(route('admin.accounting.bills.show', $bill))->assertOk();

    $viewer = sec01AdminWithPermissions(['accounting.bills.manage']);

    $this->actingAs($viewer, 'admin')
        ->get(route('admin.accounting.bills.show', $bill))
        ->assertForbidden();
});

it('denies the rbac permission matrix without the permission', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'admin')
        ->get(route('admin.rbac.permissions.index'))
        ->assertForbidden();
});

it('gates write actions independently from read actions', function () {
    $memberViewer = sec01AdminWithPermissions(['members.view']);

    $this->actingAs($memberViewer, 'admin')
        ->post(route('admin.members.store'), [])
        ->assertForbidden();

    $memberCreator = sec01AdminWithPermissions(['members.create']);

    $this->actingAs($memberCreator, 'admin')
        ->post(route('admin.members.store'), [])
        ->assertStatus(302); // validation redirect — authorization passed

    $journalViewer = sec01AdminWithPermissions(['accounting.journals.view']);

    $this->actingAs($journalViewer, 'admin')
        ->get(route('admin.accounting.journals.create'))
        ->assertForbidden();

    $journalManager = sec01AdminWithPermissions(['accounting.journals.manage']);

    $this->actingAs($journalManager, 'admin')
        ->get(route('admin.accounting.journals.create'))
        ->assertOk();
});

it('does not let members reach the admin area', function () {
    $member = User::factory()->create();

    $this->actingAs($member, 'web')
        ->get(route('admin.dashboard'))
        ->assertRedirect(route('admin.login'));
});

it('serves the point of sale only for permitted admins', function () {
    $member = User::factory()->create();

    $this->actingAs($member, 'web')->get('/commerce/pos')->assertNotFound();
    $this->actingAs($member, 'web')->post('/commerce/pos/checkout', [])->assertNotFound();
    $this->actingAs($member, 'web')->get('/commerce/stock')->assertNotFound();

    $this->actingAs($member, 'web')
        ->get(route('admin.commerce.pos'))
        ->assertRedirect(route('admin.login'));

    $withoutPermission = User::factory()->admin()->create();

    $this->actingAs($withoutPermission, 'admin')
        ->post(route('admin.commerce.pos.checkout'), [])
        ->assertForbidden();

    $cashier = sec01AdminWithPermissions(['commerce.sales.process']);

    $this->actingAs($cashier, 'admin')
        ->post(route('admin.commerce.pos.checkout'), [])
        ->assertStatus(302); // validation redirect — authorization passed
});

it('declares a capability on every admin route except the auth allowlist', function () {
    $allowlist = [
        'admin.home',
        'admin.login',
        'admin.login.attempt',
        'admin.logout',
        'admin.impersonate.stop',
        'admin.password.change',
        'admin.password.change.store',
    ];

    $ungated = collect(Route::getRoutes())
        ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'admin.'))
        ->reject(fn ($route) => in_array($route->getName(), $allowlist, true))
        ->reject(fn ($route) => collect($route->gatherMiddleware())->contains(
            fn ($middleware) => is_string($middleware)
                && (str_starts_with($middleware, 'can:') || str_starts_with($middleware, 'permission:')),
        ))
        ->map(fn ($route) => $route->getName().' ['.$route->uri().']')
        ->values()
        ->all();

    expect($ungated)->toBe([]);
});

/**
 * Every admin route that needs no URL parameters can be exercised generically.
 *
 * @return list<Illuminate\Routing\Route>
 */
function sec01ParameterlessAdminRoutes(): array
{
    return collect(Route::getRoutes())
        ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'admin.'))
        ->reject(fn ($route) => str_contains($route->uri(), '{'))
        ->values()
        ->all();
}

function sec01AdminRequestMethod($route): string
{
    $method = collect($route->methods())->first(fn (string $verb) => $verb !== 'HEAD');

    return $method ?? 'GET';
}

it('redirects guests to the admin login on every parameterless admin route', function () {
    $routes = array_values(array_filter(
        sec01ParameterlessAdminRoutes(),
        fn ($route) => ! in_array($route->getName(), ['admin.login', 'admin.login.attempt'], true),
    ));

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $this->call(sec01AdminRequestMethod($route), route($route->getName()))
            ->assertRedirect(route('admin.login'));
    }
});

it('does not let a member session reach any parameterless admin route', function () {
    $member = User::factory()->create();

    $routes = array_values(array_filter(
        sec01ParameterlessAdminRoutes(),
        fn ($route) => ! in_array($route->getName(), ['admin.login', 'admin.login.attempt'], true),
    ));

    foreach ($routes as $route) {
        $this->actingAs($member, 'web')
            ->call(sec01AdminRequestMethod($route), route($route->getName()))
            ->assertRedirect(route('admin.login'));
    }
});

it('forbids an unprivileged admin from every parameterless capability-gated route', function () {
    $ungated = [
        'admin.home',
        'admin.login',
        'admin.login.attempt',
        'admin.logout',
        'admin.password.change',
        'admin.password.change.store',
        'admin.impersonate.stop',
    ];

    $routes = array_values(array_filter(
        sec01ParameterlessAdminRoutes(),
        fn ($route) => ! in_array($route->getName(), $ungated, true),
    ));

    expect($routes)->not->toBeEmpty();

    $admin = User::factory()->admin()->create();

    foreach ($routes as $route) {
        $this->actingAs($admin, 'admin')
            ->call(sec01AdminRequestMethod($route), route($route->getName()))
            ->assertForbidden();
    }
});

it('keeps the seeded administrator role able to reach reports but not settings', function () {
    $this->seed(RbacSeeder::class);

    $admin = User::factory()->admin()->create();
    $role = Role::where('name', 'admin')->firstOrFail();
    $admin->roles()->attach($role->id, ['assigned_at' => now()]);
    $admin->load('roles.permissions');

    $this->actingAs($admin, 'admin')
        ->get(route('admin.reports.trial-balance'))
        ->assertOk();

    $this->actingAs($admin, 'admin')
        ->get(route('admin.settings.edit'))
        ->assertForbidden();
});
