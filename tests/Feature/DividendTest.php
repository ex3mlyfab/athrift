<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\CooperativeSetting;
use App\Models\Dividend;
use App\Models\DividendAllocation;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\DividendService;
use App\Services\ReconciliationService;
use App\Services\ShareService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function eq02AdminWith(array $permissions): User
{
    $admin = User::factory()->admin()->create();

    $role = Role::create([
        'name' => 'eq02_'.Str::lower(Str::random(10)),
        'label' => 'Dividend test role',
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

function eq02Line(JournalEntry $journal, string $code): ?LedgerLine
{
    $accountId = Account::where('code', $code)->value('id');

    return $journal->lines->firstWhere('account_id', $accountId);
}

/**
 * @param  array<string, int>  $quantities  keyed by member id
 */
function eq02Shareholders(array $quantities): void
{
    $service = app(ShareService::class);
    $admin = User::factory()->admin()->create();

    foreach ($quantities as $memberId => $quantity) {
        $service->purchase(User::findOrFail($memberId), $quantity, $admin);
    }
}

function eq02SetWhtRate(float $rate): void
{
    CooperativeSetting::updateOrCreate(
        ['key' => DividendService::WHT_RATE_KEY],
        ['value' => (string) $rate],
    );
}

it('declares and allocates a dividend pro rata in whole kobo', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();
    eq02Shareholders([$first->id => 3, $second->id => 1]);

    $admin = User::factory()->admin()->create();
    $dividend = app(DividendService::class)->declare('2026', today(), 1000.0, $admin);

    $allocations = $dividend->allocations()->get()->keyBy('user_id');

    expect((string) $dividend->total_amount)->toBe('1000.00')
        ->and($dividend->total_shares)->toBe(4)
        ->and((string) $allocations[$first->id]->amount)->toBe('750.00')
        ->and((string) $allocations[$second->id]->amount)->toBe('250.00')
        ->and($dividend->journalEntry)->not->toBeNull();

    $journal = $dividend->journalEntry;

    expect(eq02Line($journal, '3100')->type)->toBe('debit')
        ->and((string) eq02Line($journal, '3100')->amount)->toBe('1000.0000')
        ->and(eq02Line($journal, '2300')->type)->toBe('credit');
});

it('adds leftover kobo so allocations always sum to the declared amount', function () {
    $members = User::factory()->count(3)->create();
    eq02Shareholders([
        $members[0]->id => 1,
        $members[1]->id => 1,
        $members[2]->id => 1,
    ]);

    $dividend = app(DividendService::class)
        ->declare('2026', today(), 100.0, User::factory()->admin()->create());

    $sumKobo = (int) round((float) $dividend->allocations()->sum('amount') * 100);

    expect($sumKobo)->toBe(10000)
        ->and((float) $dividend->allocations()->max('amount'))->toBe(33.34)
        ->and((float) $dividend->allocations()->min('amount'))->toBe(33.33);
});

it('rejects a second dividend for the same financial year', function () {
    eq02Shareholders([User::factory()->create()->id => 2]);

    $service = app(DividendService::class);
    $admin = User::factory()->admin()->create();

    $service->declare('2026', today(), 500.0, $admin);

    expect(fn () => $service->declare('2026', today(), 500.0, $admin))
        ->toThrow(DomainException::class)
        ->and(Dividend::count())->toBe(1);
});

it('rejects invalid years, future basis dates and empty registers', function () {
    $service = app(DividendService::class);
    $admin = User::factory()->admin()->create();

    expect(fn () => $service->declare('26', today(), 500.0, $admin))
        ->toThrow(DomainException::class)
        ->and(fn () => $service->declare('2026', today()->addDay(), 500.0, $admin))
        ->toThrow(DomainException::class);

    eq02Shareholders([User::factory()->create()->id => 1]);

    expect(fn () => $service->declare('2026', today()->subYear(), 500.0, $admin))
        ->toThrow(DomainException::class)
        ->and(Dividend::count())->toBe(0);
});

it('pays allocations from the payable control and tags the member', function () {
    $member = User::factory()->create();
    eq02Shareholders([$member->id => 1]);

    $service = app(DividendService::class);
    $admin = User::factory()->admin()->create();
    $dividend = $service->declare('2026', today(), 500.0, $admin);

    $allocation = $dividend->allocations()->sole();
    $paid = $service->payAllocation($allocation, $admin);

    expect($paid->status)->toBe(DividendAllocation::STATUS_PAID)
        ->and($paid->paid_at)->not->toBeNull()
        ->and($dividend->fresh()->status)->toBe(Dividend::STATUS_COMPLETED);

    $journal = $paid->journalEntry;

    expect(eq02Line($journal, '2300')->type)->toBe('debit')
        ->and(eq02Line($journal, '2300')->member_id)->toBe($member->id)
        ->and(eq02Line($journal, '1000')->type)->toBe('credit')
        ->and((string) eq02Line($journal, '1000')->amount)->toBe('500.0000');
});

it('refuses to pay an allocation twice', function () {
    eq02Shareholders([User::factory()->create()->id => 1]);

    $service = app(DividendService::class);
    $admin = User::factory()->admin()->create();
    $dividend = $service->declare('2026', today(), 500.0, $admin);

    $allocation = $dividend->allocations()->sole();
    $service->payAllocation($allocation, $admin);

    expect(fn () => $service->payAllocation($allocation->fresh(), $admin))
        ->toThrow(DomainException::class);
});

it('pays every pending allocation and clarifies the completed dividend', function () {
    $members = User::factory()->count(3)->create();
    eq02Shareholders([
        $members[0]->id => 1,
        $members[1]->id => 2,
        $members[2]->id => 3,
    ]);

    $service = app(DividendService::class);
    $admin = User::factory()->admin()->create();
    $dividend = $service->declare('2026', today(), 600.0, $admin);

    $paid = $service->payPending($dividend, $admin);

    expect($paid)->toBe(3)
        ->and($service->payPending($dividend->fresh(), $admin))->toBe(0)
        ->and($dividend->fresh()->status)->toBe(Dividend::STATUS_COMPLETED)
        ->and(DividendAllocation::where('status', DividendAllocation::STATUS_PAID)->count())->toBe(3);
});

it('renders the dividend register and shows pending totals for viewers', function () {
    eq02Shareholders([User::factory()->create()->id => 2]);

    app(DividendService::class)->declare(
        '2026',
        today(),
        400.0,
        User::factory()->admin()->create(),
    );

    $viewer = eq02AdminWith(['equity.view']);
    $dividend = Dividend::sole();

    $this->actingAs($viewer, 'admin')
        ->get(route('admin.equity.dividends.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/equity/dividends/index')
            ->where('summary.pending_amount', 400)
            ->where('summary.pending_count', 1)
            ->where('can.manage', false)
            ->has('dividends.data', 1)
        );

    $this->actingAs($viewer, 'admin')
        ->get(route('admin.equity.dividends.show', $dividend))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/equity/dividends/show')
            ->where('summary.pending_count', 1)
            ->has('dividend.allocations', 1)
        );
});

it('declares and pays dividends through the admin routes', function () {
    eq02Shareholders([User::factory()->create()->id => 2]);

    $manager = eq02AdminWith(['equity.view', 'equity.dividends.manage']);

    $this->actingAs($manager, 'admin')
        ->post(route('admin.equity.dividends.store'), [
            'financial_year' => '2026',
            'basis_date' => today()->toDateString(),
            'amount' => 250,
        ])
        ->assertSessionHasNoErrors();

    $dividend = Dividend::sole();

    $this->actingAs($manager, 'admin')
        ->post(route('admin.equity.dividends.pay-pending', $dividend))
        ->assertSessionHasNoErrors();

    expect($dividend->fresh()->status)->toBe(Dividend::STATUS_COMPLETED);
});

it('forbids declaring dividends without the manage permission', function () {
    eq02Shareholders([User::factory()->create()->id => 1]);

    $viewer = eq02AdminWith(['equity.view']);

    $this->actingAs($viewer, 'admin')
        ->post(route('admin.equity.dividends.store'), [
            'financial_year' => '2026',
            'basis_date' => today()->toDateString(),
            'amount' => 250,
        ])
        ->assertForbidden();
});

it('withholds tax at the configured rate when declaring', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();
    eq02Shareholders([$first->id => 3, $second->id => 1]);
    eq02SetWhtRate(10);

    $dividend = app(DividendService::class)
        ->declare('2026', today(), 1000.0, User::factory()->admin()->create());

    $allocations = $dividend->allocations()->get()->keyBy('user_id');

    expect((string) $dividend->wht_rate)->toBe('10.00')
        ->and((string) $dividend->wht_total)->toBe('100.00')
        ->and((string) $allocations[$first->id]->wht_amount)->toBe('75.00')
        ->and((string) $allocations[$second->id]->wht_amount)->toBe('25.00')
        ->and(eq02Line($dividend->journalEntry, '2500'))->toBeNull();
});

it('pays the net dividend and accrues the withheld tax', function () {
    $member = User::factory()->create();
    eq02Shareholders([$member->id => 1]);
    eq02SetWhtRate(10);

    $service = app(DividendService::class);
    $admin = User::factory()->admin()->create();
    $dividend = $service->declare('2026', today(), 500.0, $admin);
    $paid = $service->payAllocation($dividend->allocations()->sole(), $admin);

    $journal = $paid->journalEntry;

    expect((string) $paid->wht_amount)->toBe('50.00')
        ->and(eq02Line($journal, '2300')->type)->toBe('debit')
        ->and((string) eq02Line($journal, '2300')->amount)->toBe('500.0000')
        ->and(eq02Line($journal, '2300')->member_id)->toBe($member->id)
        ->and(eq02Line($journal, '1000')->type)->toBe('credit')
        ->and((string) eq02Line($journal, '1000')->amount)->toBe('450.0000')
        ->and(eq02Line($journal, '2500')->type)->toBe('credit')
        ->and((string) eq02Line($journal, '2500')->amount)->toBe('50.0000')
        ->and(eq02Line($journal, '2500')->member_id)->toBe($member->id);
});

it('omits the cash line when the whole dividend is withheld', function () {
    $member = User::factory()->create();
    eq02Shareholders([$member->id => 1]);
    eq02SetWhtRate(100);

    $service = app(DividendService::class);
    $admin = User::factory()->admin()->create();
    $dividend = $service->declare('2026', today(), 500.0, $admin);
    $paid = $service->payAllocation($dividend->allocations()->sole(), $admin);

    $journal = $paid->journalEntry;

    expect($journal->lines)->toHaveCount(2)
        ->and(eq02Line($journal, '1000'))->toBeNull()
        ->and((string) eq02Line($journal, '2500')->amount)->toBe('500.0000');
});

it('reports withheld tax in reconciliation until it is remitted', function () {
    $member = User::factory()->create();
    eq02Shareholders([$member->id => 1]);
    eq02SetWhtRate(10);

    $service = app(DividendService::class);
    $admin = User::factory()->admin()->create();
    $dividend = $service->declare('2026', today(), 500.0, $admin);
    $allocation = $dividend->allocations()->sole();
    $service->payAllocation($allocation, $admin);

    $reconciliation = app(ReconciliationService::class);

    expect($reconciliation->check('dividends'))->toBe([]);

    $allocation->update(['wht_amount' => '40.00']);

    $rows = $reconciliation->check('dividends');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['subject'])->toBe('wht')
        ->and($rows[0]['expected'])->toBe('40.00')
        ->and($rows[0]['actual'])->toBe('50.00');
});

it('remits withheld tax once every allocation has been paid', function () {
    $members = User::factory()->count(2)->create();
    eq02Shareholders([
        $members[0]->id => 1,
        $members[1]->id => 1,
    ]);
    eq02SetWhtRate(10);

    $service = app(DividendService::class);
    $admin = User::factory()->admin()->create();
    $dividend = $service->declare('2026', today(), 1000.0, $admin);

    expect(fn () => $service->remitWht($dividend, $admin))
        ->toThrow(DomainException::class);

    $service->payPending($dividend, $admin);

    $remitted = $service->remitWht($dividend->fresh(), $admin);
    $journal = $remitted->whtRemittanceEntry;

    expect($remitted->wht_remitted_at)->not->toBeNull()
        ->and((string) $remitted->wht_total)->toBe('100.00')
        ->and(eq02Line($journal, '2500')->type)->toBe('debit')
        ->and((string) eq02Line($journal, '2500')->amount)->toBe('100.0000')
        ->and((string) eq02Line($journal, '1000')->amount)->toBe('100.0000')
        ->and(app(ReconciliationService::class)->check('dividends'))->toBe([]);

    expect(fn () => $service->remitWht($remitted, $admin))
        ->toThrow(DomainException::class);
});

it('remits withholding tax through the admin route', function () {
    eq02Shareholders([User::factory()->create()->id => 1]);
    eq02SetWhtRate(10);

    $manager = eq02AdminWith(['equity.view', 'equity.dividends.manage']);

    $this->actingAs($manager, 'admin')
        ->post(route('admin.equity.dividends.store'), [
            'financial_year' => '2026',
            'basis_date' => today()->toDateString(),
            'amount' => 500,
        ])
        ->assertSessionHasNoErrors();

    $dividend = Dividend::sole();

    $this->actingAs($manager, 'admin')
        ->post(route('admin.equity.dividends.pay-pending', $dividend))
        ->assertSessionHasNoErrors();

    $this->actingAs($manager, 'admin')
        ->post(route('admin.equity.dividends.remit-wht', $dividend))
        ->assertSessionHasNoErrors();

    expect($dividend->fresh()->wht_remitted_at)->not->toBeNull();

    $viewer = eq02AdminWith(['equity.view']);

    $this->actingAs($viewer, 'admin')
        ->post(route('admin.equity.dividends.remit-wht', $dividend))
        ->assertForbidden();
});

it('persists and validates the dividend withholding rate', function () {
    $admin = eq02AdminWith(['settings.view', 'settings.edit']);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.settings.update'), ['dividend_wht_rate' => '7.5'])
        ->assertSessionHasNoErrors();

    expect(CooperativeSetting::find(DividendService::WHT_RATE_KEY)?->value)->toBe('7.5')
        ->and(app(DividendService::class)->whtRate())->toBe(7.5);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.settings.update'), ['dividend_wht_rate' => '101'])
        ->assertSessionHasErrors(['dividend_wht_rate']);
});
