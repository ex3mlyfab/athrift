<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\CooperativeSetting;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ShareTransaction;
use App\Models\User;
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

function eq01AdminWith(array $permissions): User
{
    $admin = User::factory()->admin()->create();

    $role = Role::create([
        'name' => 'eq01_'.Str::lower(Str::random(10)),
        'label' => 'Equity test role',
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

function eq01Line(JournalEntry $journal, string $code): ?LedgerLine
{
    $accountId = Account::where('code', $code)->value('id');

    return $journal->lines->firstWhere('account_id', $accountId);
}

it('records a purchase at the default par value and posts to share capital', function () {
    $member = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $transaction = app(ShareService::class)->purchase($member, 10, $admin, 'Initial allotment');

    expect((string) $transaction->unit_price)->toBe('100.00')
        ->and((string) $transaction->amount)->toBe('1000.00')
        ->and($transaction->quantity)->toBe(10)
        ->and($transaction->journalEntry)->not->toBeNull();

    $journal = $transaction->journalEntry;

    expect(eq01Line($journal, '1000')->type)->toBe('debit')
        ->and(eq01Line($journal, '1000')->member_id)->toBe($member->id)
        ->and((string) eq01Line($journal, '1000')->amount)->toBe('1000.0000')
        ->and(eq01Line($journal, '3000')->type)->toBe('credit')
        ->and(eq01Line($journal, '3000')->member_id)->toBe($member->id);
});

it('uses the configured par value when one is set', function () {
    CooperativeSetting::create([
        'key' => ShareService::PAR_VALUE_KEY,
        'value' => '250',
    ]);

    $transaction = app(ShareService::class)->purchase(
        User::factory()->create(),
        4,
        User::factory()->admin()->create(),
    );

    expect((string) $transaction->unit_price)->toBe('250.00')
        ->and((string) $transaction->amount)->toBe('1000.00');
});

it('rejects purchases from inactive members and non-positive quantities', function () {
    $service = app(ShareService::class);
    $admin = User::factory()->admin()->create();
    $pending = User::factory()->pending()->create();

    expect(fn () => $service->purchase($pending, 5, $admin))
        ->toThrow(DomainException::class)
        ->and(fn () => $service->purchase(User::factory()->create(), 0, $admin))
        ->toThrow(DomainException::class)
        ->and(ShareTransaction::count())->toBe(0);
});

it('sums member holdings from the append-only register', function () {
    $service = app(ShareService::class);
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();

    $service->purchase($member, 3, $admin);
    $service->purchase($member, 7, $admin);

    expect($service->holdings($member))->toBe(10)
        ->and($service->holdingsByMember())->toBe([$member->id => 10]);
});

it('persists the par value through cooperative settings', function () {
    $admin = eq01AdminWith(['settings.view', 'settings.edit']);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.settings.update'), ['share_par_value' => '150'])
        ->assertSessionHasNoErrors();

    expect(CooperativeSetting::find(ShareService::PAR_VALUE_KEY)?->value)->toBe('150')
        ->and(app(ShareService::class)->parValue())->toBe(150.0);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.settings.update'), ['share_par_value' => '0'])
        ->assertSessionHasErrors(['share_par_value']);
});

it('renders the share register with summary and par value', function () {
    $viewer = eq01AdminWith(['equity.view']);
    $admin = User::factory()->admin()->create();

    app(ShareService::class)->purchase(User::factory()->create(), 6, $admin);

    $this->actingAs($viewer, 'admin')
        ->get(route('admin.equity.shares.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/equity/shares')
            ->where('summary.total_shares', 6)
            ->where('summary.holders', 1)
            ->where('parValue', 100)
            ->where('can.manage', false)
            ->has('transactions.data', 1)
            ->has('members')
        );
});

it('lets holders with manage permission buy shares from the register', function () {
    $manager = eq01AdminWith(['equity.view', 'equity.shares.manage']);
    $member = User::factory()->create();

    $this->actingAs($manager, 'admin')
        ->post(route('admin.equity.shares.store'), [
            'user_id' => $member->id,
            'quantity' => 8,
            'note' => 'Cash paid at the desk',
        ])
        ->assertSessionHasNoErrors();

    expect(ShareTransaction::where('user_id', $member->id)->sole()->quantity)->toBe(8)
        ->and(JournalEntry::where('idempotency_key', 'like', 'share.purchase:%')->count())->toBe(1);
});

it('forbids viewers without the shares permission from recording purchases', function () {
    $viewer = eq01AdminWith(['equity.view']);

    $this->actingAs($viewer, 'admin')
        ->post(route('admin.equity.shares.store'), [
            'user_id' => User::factory()->create()->id,
            'quantity' => 5,
        ])
        ->assertForbidden();
});
