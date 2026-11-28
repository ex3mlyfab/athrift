<?php

use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\SavingsContribution;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Services\SavingsService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function sec12Account(float $balance = 0): array
{
    $user = User::factory()->create();

    $plan = SavingsPlan::create([
        'name' => 'Auto Save',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    $account = UserSavingsAccount::create([
        'user_id' => $user->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => $balance,
    ]);

    return [$user, $account];
}

function sec12JournalFor(SavingsContribution $contribution): JournalEntry
{
    return JournalEntry::where('idempotency_key', 'savings.'.$contribution->type.':'.$contribution->id)->firstOrFail();
}

function sec12ConfirmAsAdmin(SavingsContribution $contribution): void
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    test()->post(route('admin.savings.contributions.confirm', $contribution))->assertRedirect();
}

it('posts a balanced journal entry when a declared deposit is confirmed', function () {
    [$user, $account] = sec12Account();

    $this->actingAs($user)
        ->post(route('portal.savings.deposits.store', $account->id), [
            'amount' => 1500,
            'idempotency_key' => 'deposit-key-1',
        ])
        ->assertRedirect();

    expect((float) $account->fresh()->balance)->toBe(0.0);

    $contribution = SavingsContribution::sole();

    expect($contribution->type)->toBe('deposit')
        ->and($contribution->status)->toBe('pending')
        ->and($contribution->idempotency_key)->toBe('deposit-key-1');

    sec12ConfirmAsAdmin($contribution);

    expect((float) $account->fresh()->balance)->toBe(1500.0)
        ->and($contribution->fresh()->status)->toBe('completed');

    $journal = sec12JournalFor($contribution);

    expect($journal->status)->toBe('posted');

    $debit = $journal->lines()->where('type', 'debit')->sole();
    $credit = $journal->lines()->where('type', 'credit')->sole();

    expect($debit->account->code)->toBe('1000')
        ->and((float) $debit->amount)->toBe(1500.0)
        ->and($credit->account->code)->toBe('2100')
        ->and((float) $credit->amount)->toBe(1500.0);
});

it('replays the same declaration without creating a second pending row', function () {
    [$user, $account] = sec12Account();

    foreach ([1, 2] as $attempt) {
        $this->actingAs($user)
            ->post(route('portal.savings.deposits.store', $account->id), [
                'amount' => 1500,
                'idempotency_key' => 'double-click-key',
            ])
            ->assertRedirect();
    }

    expect((float) $account->fresh()->balance)->toBe(0.0)
        ->and(SavingsContribution::count())->toBe(1)
        ->and(JournalEntry::count())->toBe(0);

    sec12ConfirmAsAdmin(SavingsContribution::sole());

    expect((float) $account->fresh()->balance)->toBe(1500.0)
        ->and(SavingsContribution::count())->toBe(1)
        ->and(JournalEntry::count())->toBe(1);
});

it('keeps the balance correct when two stale account models deposit in sequence', function () {
    [$user, $account] = sec12Account();

    $staleOne = UserSavingsAccount::findOrFail($account->id);
    $staleTwo = UserSavingsAccount::findOrFail($account->id);

    $service = app(SavingsService::class);
    $service->deposit($staleOne, 1000, null, $user->id);
    $service->deposit($staleTwo, 500, null, $user->id);

    expect((float) $account->fresh()->balance)->toBe(1500.0)
        ->and(SavingsContribution::where('type', 'deposit')->count())->toBe(2)
        ->and(JournalEntry::where('status', 'posted')->count())->toBe(2);
});

it('blocks member-initiated withdrawals while the flag is off', function () {
    [$user, $account] = sec12Account(1000);

    $this->actingAs($user)
        ->post(route('portal.savings.withdraw', $account->id), ['amount' => 100])
        ->assertForbidden();

    expect((float) $account->fresh()->balance)->toBe(1000.0)
        ->and(SavingsContribution::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0);
});

it('rejects a withdrawal above the available balance when withdrawals are enabled', function () {
    config(['savings.member_withdrawals_enabled' => true]);

    [$user, $account] = sec12Account(1000);

    $this->actingAs($user)
        ->post(route('portal.savings.withdraw', $account->id), ['amount' => 1200])
        ->assertSessionHasErrors('amount');

    expect((float) $account->fresh()->balance)->toBe(1000.0)
        ->and(SavingsContribution::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0);
});

it('posts a balanced journal entry for an enabled withdrawal', function () {
    config(['savings.member_withdrawals_enabled' => true]);

    [$user, $account] = sec12Account(1000);

    $this->actingAs($user)
        ->post(route('portal.savings.withdraw', $account->id), [
            'amount' => 400,
            'idempotency_key' => 'withdraw-key-1',
        ])
        ->assertRedirect();

    expect((float) $account->fresh()->balance)->toBe(600.0);

    $contribution = SavingsContribution::sole();

    expect($contribution->type)->toBe('withdrawal')
        ->and((float) $contribution->amount)->toBe(-400.0);

    $journal = sec12JournalFor($contribution);

    $debit = $journal->lines()->where('type', 'debit')->sole();
    $credit = $journal->lines()->where('type', 'credit')->sole();

    expect($debit->account->code)->toBe('2100')
        ->and((float) $debit->amount)->toBe(400.0)
        ->and($credit->account->code)->toBe('1000')
        ->and((float) $credit->amount)->toBe(400.0)
        ->and($journal->status)->toBe('posted');
});

it('cannot race two stale models into a negative balance', function () {
    config(['savings.member_withdrawals_enabled' => true]);

    [$user, $account] = sec12Account(1000);

    $staleOne = UserSavingsAccount::findOrFail($account->id);
    $staleTwo = UserSavingsAccount::findOrFail($account->id);

    $service = app(SavingsService::class);
    $service->withdraw($staleOne, 800, null, $user->id);

    expect(fn () => $service->withdraw($staleTwo, 800, null, $user->id))
        ->toThrow(DomainException::class);

    expect((float) $account->fresh()->balance)->toBe(200.0)
        ->and(SavingsContribution::where('type', 'withdrawal')->count())->toBe(1)
        ->and(JournalEntry::count())->toBe(1);
});
