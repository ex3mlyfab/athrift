<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\MemberFine;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SavingsContribution;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Services\FineService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function eq03AdminWith(array $permissions): User
{
    $admin = User::factory()->admin()->create();

    $role = Role::create([
        'name' => 'eq03_'.Str::lower(Str::random(10)),
        'label' => 'Fine test role',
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

function eq03Line(JournalEntry $journal, string $code): ?LedgerLine
{
    $accountId = Account::where('code', $code)->value('id');

    return $journal->lines->firstWhere('account_id', $accountId);
}

function eq03SavingsAccount(User $member, float $balance): UserSavingsAccount
{
    $plan = SavingsPlan::create([
        'name' => 'Fine Plan',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    return UserSavingsAccount::create([
        'user_id' => $member->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => $balance,
    ]);
}

it('records a cash fine against the fine revenue account', function () {
    $member = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $fine = app(FineService::class)->record($member, 500.0, 'Late attendance', MemberFine::CHANNEL_CASH, $admin);

    expect((string) $fine->amount)->toBe('500.00')
        ->and($fine->status)->toBe(MemberFine::STATUS_RECORDED)
        ->and($fine->savings_account_id)->toBeNull()
        ->and($fine->reference)->toStartWith('FIN-');

    $journal = $fine->journalEntry;

    expect(eq03Line($journal, '1000')->type)->toBe('debit')
        ->and(eq03Line($journal, '1000')->member_id)->toBe($member->id)
        ->and(eq03Line($journal, '4200')->type)->toBe('credit')
        ->and((string) eq03Line($journal, '4200')->amount)->toBe('500.0000');
});

it('collects a fine from savings and explains the debit on the statement', function () {
    $member = User::factory()->create();
    $account = eq03SavingsAccount($member, 1000);
    $admin = User::factory()->admin()->create();

    $fine = app(FineService::class)->record($member, 250.0, 'Absence', MemberFine::CHANNEL_SAVINGS, $admin);

    expect((float) $account->fresh()->balance)->toBe(750.0)
        ->and($fine->savings_account_id)->toBe($account->id)
        ->and($fine->journalEntry)->not->toBeNull();

    $contribution = SavingsContribution::sole();

    expect($contribution->type)->toBe('fee')
        ->and((float) $contribution->amount)->toBe(-250.0)
        ->and($contribution->user_savings_account_id)->toBe($account->id);

    $journal = $fine->journalEntry;

    expect(eq03Line($journal, '2100')->type)->toBe('debit')
        ->and(eq03Line($journal, '2100')->member_id)->toBe($member->id)
        ->and(eq03Line($journal, '4200')->type)->toBe('credit')
        ->and((string) eq03Line($journal, '4200')->amount)->toBe('250.0000');
});

it('rejects a savings fine when the member cannot cover it', function () {
    $member = User::factory()->create();
    eq03SavingsAccount($member, 100);
    $admin = User::factory()->admin()->create();

    expect(fn () => app(FineService::class)->record($member, 500.0, 'Damage', MemberFine::CHANNEL_SAVINGS, $admin))
        ->toThrow(DomainException::class);

    expect(MemberFine::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0)
        ->and((float) UserSavingsAccount::sole()->balance)->toBe(100.0);
});

it('validates the fine target, amount, reason and channel', function () {
    $service = app(FineService::class);
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();
    $otherAdmin = User::factory()->admin()->create();

    expect(fn () => $service->record($otherAdmin, 100.0, 'Nope', MemberFine::CHANNEL_CASH, $admin))
        ->toThrow(DomainException::class)
        ->and(fn () => $service->record($member, 0.0, 'Nope', MemberFine::CHANNEL_CASH, $admin))
        ->toThrow(DomainException::class)
        ->and(fn () => $service->record($member, 100.0, '   ', MemberFine::CHANNEL_CASH, $admin))
        ->toThrow(DomainException::class)
        ->and(fn () => $service->record($member, 100.0, 'Nope', 'cheque', $admin))
        ->toThrow(DomainException::class)
        ->and(MemberFine::count())->toBe(0);
});

it('renders the fines ledger with member savings balances', function () {
    $viewer = eq03AdminWith(['equity.view']);
    $member = User::factory()->create();
    eq03SavingsAccount($member, 400);

    app(FineService::class)->record($member, 100.0, 'Noise', MemberFine::CHANNEL_CASH, User::factory()->admin()->create());

    $this->actingAs($viewer, 'admin')
        ->get(route('admin.equity.fines.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/equity/fines')
            ->where('summary.total', 100)
            ->where('summary.cash', 100)
            ->where('can.manage', false)
            ->has('fines.data', 1)
            ->has('members', 1)
            ->where('members.0.savings_balance', 400)
        );
});

it('records fines through the admin route with permission', function () {
    $manager = eq03AdminWith(['equity.view', 'equity.fines.manage']);
    $member = User::factory()->create();
    eq03SavingsAccount($member, 600);

    $this->actingAs($manager, 'admin')
        ->post(route('admin.equity.fines.store'), [
            'user_id' => $member->id,
            'amount' => 150,
            'reason' => 'Missed meeting',
            'channel' => 'savings',
        ])
        ->assertSessionHasNoErrors();

    expect(MemberFine::sole()->collected_via)->toBe(MemberFine::CHANNEL_SAVINGS)
        ->and((float) UserSavingsAccount::sole()->fresh()->balance)->toBe(450.0);
});

it('forbids viewers without the fines permission from recording fines', function () {
    $viewer = eq03AdminWith(['equity.view']);

    $this->actingAs($viewer, 'admin')
        ->post(route('admin.equity.fines.store'), [
            'user_id' => User::factory()->create()->id,
            'amount' => 150,
            'reason' => 'Missed meeting',
            'channel' => 'cash',
        ])
        ->assertForbidden();
});
