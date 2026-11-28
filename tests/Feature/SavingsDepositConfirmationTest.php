<?php

use App\Models\ActivityLog;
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

function gap03Account(float $balance = 0): array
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

function gap03Admin(string $role = 'admin'): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', $role)->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function gap03Declare(User $member, UserSavingsAccount $account, array $overrides = [])
{
    return test()->actingAs($member)
        ->post(route('portal.savings.deposits.store', $account->id), array_merge([
            'amount' => 1500,
            'channel' => 'bank_transfer',
            'external_reference' => 'TRX-99881',
            'idempotency_key' => 'gap03-'.uniqid(),
        ], $overrides));
}

it('declares a deposit without moving money', function () {
    [$member, $account] = gap03Account(500);

    gap03Declare($member, $account)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $contribution = SavingsContribution::sole();

    expect((float) $account->fresh()->balance)->toBe(500.0)
        ->and($contribution->type)->toBe('deposit')
        ->and($contribution->status)->toBe('pending')
        ->and($contribution->channel)->toBe('bank_transfer')
        ->and($contribution->external_reference)->toBe('TRX-99881')
        ->and($contribution->declared_at)->not->toBeNull()
        ->and($contribution->confirmed_at)->toBeNull()
        ->and($contribution->confirmed_by_id)->toBeNull()
        ->and(JournalEntry::count())->toBe(0)
        ->and(ActivityLog::where('action', 'savings.deposit.declared')->exists())->toBeTrue();
});

it('credits the balance and posts the ledger when finance confirms', function () {
    [$member, $account] = gap03Account();
    gap03Declare($member, $account);

    $admin = gap03Admin();
    $contribution = SavingsContribution::sole();

    $this->post(route('admin.savings.contributions.confirm', $contribution))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $contribution->refresh();

    expect((float) $account->fresh()->balance)->toBe(1500.0)
        ->and($contribution->status)->toBe('completed')
        ->and($contribution->confirmed_at)->not->toBeNull()
        ->and($contribution->confirmed_by_id)->toBe($admin->id);

    $journal = JournalEntry::where('idempotency_key', 'savings.deposit:'.$contribution->id)->sole();

    expect($journal->status)->toBe('posted')
        ->and((float) $journal->lines()->where('type', 'debit')->sole()->amount)->toBe(1500.0)
        ->and((float) $journal->lines()->where('type', 'credit')->sole()->amount)->toBe(1500.0);
});

it('treats a repeated confirmation as a no-op', function () {
    [$member, $account] = gap03Account();
    gap03Declare($member, $account);

    gap03Admin();
    $contribution = SavingsContribution::sole();

    $this->post(route('admin.savings.contributions.confirm', $contribution))->assertRedirect();
    $this->post(route('admin.savings.contributions.confirm', $contribution))->assertRedirect();

    expect((float) $account->fresh()->balance)->toBe(1500.0)
        ->and(JournalEntry::count())->toBe(1)
        ->and(SavingsContribution::sole()->status)->toBe('completed');
});

it('rejects a declaration without touching the balance', function () {
    [$member, $account] = gap03Account();
    gap03Declare($member, $account);

    gap03Admin();
    $contribution = SavingsContribution::sole();

    $this->post(route('admin.savings.contributions.reject', $contribution), [
        'reason' => 'No matching bank credit found.',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $contribution->refresh();

    expect((float) $account->fresh()->balance)->toBe(0.0)
        ->and($contribution->status)->toBe('failed')
        ->and($contribution->failure_reason)->toBe('No matching bank credit found.')
        ->and($contribution->confirmed_at)->toBeNull()
        ->and(JournalEntry::count())->toBe(0)
        ->and(ActivityLog::where('action', 'savings.deposit.rejected')->exists())->toBeTrue();
});

it('blocks portal members from confirming their own deposits', function () {
    [$member, $account] = gap03Account();
    gap03Declare($member, $account);

    $contribution = SavingsContribution::sole();

    $this->actingAs($member)
        ->post(route('admin.savings.contributions.confirm', $contribution))
        ->assertRedirect();

    expect((float) $account->fresh()->balance)->toBe(0.0)
        ->and($contribution->fresh()->status)->toBe('pending')
        ->and(JournalEntry::count())->toBe(0);
});

it('blocks staff without the approval permission', function () {
    [$member, $account] = gap03Account();
    gap03Declare($member, $account);

    gap03Admin('auditor');
    $contribution = SavingsContribution::sole();

    $this->post(route('admin.savings.contributions.confirm', $contribution))->assertForbidden();

    expect((float) $account->fresh()->balance)->toBe(0.0)
        ->and($contribution->fresh()->status)->toBe('pending');
});

it('keeps pending declarations out of the member transaction feed', function () {
    [$member, $account] = gap03Account();

    app(SavingsService::class)->deposit($account, 2000, null, $member->id);
    gap03Declare($member, $account, ['idempotency_key' => 'gap03-pending']);

    $this->actingAs($member)
        ->get(route('portal.transactions'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('portal/transactions')
            ->has('transactions', 1)
            ->where('transactions.0.status', 'completed'));
});

it('lists pending declarations for finance staff', function () {
    $this->withoutVite();

    [$member, $account] = gap03Account();
    gap03Declare($member, $account);

    gap03Admin();

    $this->get(route('admin.savings.contributions.pending'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/savings/pending')
            ->has('contributions.data', 1)
            ->where('contributions.data.0.amount', 1500)
            ->where('can.approve', true));
});
