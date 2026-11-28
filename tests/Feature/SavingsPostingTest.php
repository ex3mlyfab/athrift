<?php

use App\Accounting\Exceptions\UnmappedPurposeException;
use App\Models\Account;
use App\Models\AccountMapping;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\SavingsContribution;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Services\SavingsService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function acc06Member(): User
{
    return User::factory()->create(['type' => 'member']);
}

function acc06Account(User $member, float $balance = 0): UserSavingsAccount
{
    $plan = SavingsPlan::create([
        'name' => 'ACC-06 Plan '.uniqid(),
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

function acc06Line(JournalEntry $journal, string $code): LedgerLine
{
    $accountId = Account::where('code', $code)->value('id');

    return $journal->lines->firstWhere('account_id', $accountId);
}

it('posts a savings deposit to cash and the member control account', function () {
    $member = acc06Member();
    $account = acc06Account($member);
    $service = app(SavingsService::class);

    $contribution = $service->deposit($account, 1500.50, 'acc06:deposit:1', $member->id);

    $journal = JournalEntry::where('idempotency_key', 'savings.deposit:'.$contribution->id)->firstOrFail();

    expect($journal->status)->toBe('posted')
        ->and($journal->source_id)->toBe($contribution->id)
        ->and(acc06Line($journal, '1000')->type)->toBe('debit')
        ->and((string) acc06Line($journal, '1000')->amount)->toBe('1500.5000')
        ->and(acc06Line($journal, '2100')->type)->toBe('credit')
        ->and(acc06Line($journal, '2100')->member_id)->toBe($member->id)
        ->and((float) $account->fresh()->balance)->toBe(1500.5)
        ->and($service->memberLedgerBalance($member->id))->toBe('1500.50');
});

it('posts a withdrawal against the member control account', function () {
    $member = acc06Member();
    $account = acc06Account($member);
    $service = app(SavingsService::class);

    $service->deposit($account, 2000, 'acc06:deposit:2', $member->id);
    $withdrawal = $service->withdraw($account->fresh(), 750, 'acc06:withdraw:1', $member->id);

    $journal = JournalEntry::where('idempotency_key', 'savings.withdrawal:'.$withdrawal->id)->firstOrFail();

    expect(acc06Line($journal, '2100')->type)->toBe('debit')
        ->and(acc06Line($journal, '2100')->member_id)->toBe($member->id)
        ->and(acc06Line($journal, '1000')->type)->toBe('credit')
        ->and((float) $account->fresh()->balance)->toBe(1250.0)
        ->and($service->memberLedgerBalance($member->id))->toBe('1250.00');
});

it('uses the recurring debit event key for scheduled deposits', function () {
    $member = acc06Member();
    $account = acc06Account($member);
    $service = app(SavingsService::class);

    $contribution = $service->deposit($account, 500, 'acc06:recurring:1', null, 'recurring_debit');

    $journal = JournalEntry::where('idempotency_key', 'savings.recurring_debit:'.$contribution->id)->firstOrFail();

    expect($contribution->type)->toBe('deposit')
        ->and(acc06Line($journal, '1000')->type)->toBe('debit')
        ->and(acc06Line($journal, '2100')->type)->toBe('credit')
        ->and($service->memberLedgerBalance($member->id))->toBe('500.00');
});

it('posts interest credited to a savings account as an interest expense', function () {
    $member = acc06Member();
    $account = acc06Account($member);
    $service = app(SavingsService::class);

    $interest = $service->creditInterest($account, 250, 'acc06:interest:1', $member->id);

    $journal = JournalEntry::where('idempotency_key', 'savings.interest_credit:'.$interest->id)->firstOrFail();

    expect($interest->type)->toBe('interest')
        ->and(acc06Line($journal, '5200')->type)->toBe('debit')
        ->and(acc06Line($journal, '2100')->type)->toBe('credit')
        ->and(acc06Line($journal, '2100')->member_id)->toBe($member->id)
        ->and((float) $account->fresh()->balance)->toBe(250.0)
        ->and($service->memberLedgerBalance($member->id))->toBe('250.00');
});

it('moves savings between members in one internal transfer journal', function () {
    $sender = acc06Member();
    $receiver = acc06Member();
    $from = acc06Account($sender);
    $to = acc06Account($receiver);
    $service = app(SavingsService::class);

    $service->deposit($from, 1000, 'acc06:deposit:3', $sender->id);

    $transfer = $service->transferInternal($from->fresh(), $to, 400, 'acc06:transfer:1', $sender->id);

    $journal = JournalEntry::where('idempotency_key', 'savings.transfer_internal:'.$transfer->id)->firstOrFail();

    expect($journal->lines)->toHaveCount(2)
        ->and(acc06Line($journal, '2100')->type)->toBe('debit')
        ->and(acc06Line($journal, '2100')->member_id)->toBe($sender->id)
        ->and((float) $from->fresh()->balance)->toBe(600.0)
        ->and((float) $to->fresh()->balance)->toBe(400.0)
        ->and($service->memberLedgerBalance($sender->id))->toBe('600.00')
        ->and($service->memberLedgerBalance($receiver->id))->toBe('400.00');
});

it('replays a savings deposit without duplicating money or journals', function () {
    $member = acc06Member();
    $account = acc06Account($member);
    $service = app(SavingsService::class);

    $first = $service->deposit($account, 900, 'acc06:replay:1', $member->id);
    $second = $service->deposit($account->fresh(), 900, 'acc06:replay:1', $member->id);

    expect($second->id)->toBe($first->id)
        ->and(SavingsContribution::count())->toBe(1)
        ->and(JournalEntry::count())->toBe(1)
        ->and((float) $account->fresh()->balance)->toBe(900.0);
});

it('rolls back the contribution and balance when the journal cannot post', function () {
    $member = acc06Member();
    $account = acc06Account($member);
    $service = app(SavingsService::class);

    AccountMapping::where('purpose', 'cash.bank')->delete();

    expect(fn () => $service->deposit($account, 100, 'acc06:rollback:1'))
        ->toThrow(UnmappedPurposeException::class);

    expect(SavingsContribution::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0)
        ->and((float) $account->fresh()->balance)->toBe(0.0);
});

it('refuses to transfer when the source cannot cover it', function () {
    $sender = acc06Member();
    $receiver = acc06Member();
    $from = acc06Account($sender);
    $to = acc06Account($receiver);

    expect(fn () => app(SavingsService::class)->transferInternal($from, $to, 100, 'acc06:transfer:empty'))
        ->toThrow(DomainException::class, 'Insufficient available balance');
});

it('refuses to credit a savings account that is no longer active', function () {
    $member = acc06Member();
    $account = acc06Account($member);
    $account->update(['status' => 'closed']);

    $service = app(SavingsService::class);

    expect(fn () => $service->deposit($account->fresh(), 500, 'acc06:closed:1'))
        ->toThrow(DomainException::class, 'This savings account is not open for new credits.');

    expect(fn () => $service->creditInterest($account->fresh(), 50, 'acc06:closed:2'))
        ->toThrow(DomainException::class, 'This savings account is not open for new credits.');

    expect(fn () => $service->withdraw($account->fresh(), 10, 'acc06:closed:3'))
        ->toThrow(DomainException::class, 'This savings account is closed.');

    expect(SavingsContribution::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0);
});

it('accrues monthly savings interest from the plan rate', function () {
    $member = acc06Member();
    $plan = SavingsPlan::create([
        'name' => 'Interest Plan',
        'type' => 'regular',
        'interest_rate' => 12,
        'minimum_balance' => 0,
    ]);
    $account = UserSavingsAccount::create([
        'user_id' => $member->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => 1200,
    ]);

    $this->artisan('savings:credit-interest', ['period' => '2026-10', '--dry-run' => true])
        ->assertSuccessful();

    expect((float) $account->fresh()->balance)->toBe(1200.0)
        ->and(SavingsContribution::count())->toBe(0);

    $this->artisan('savings:credit-interest', ['period' => '2026-10'])->assertSuccessful();

    $contribution = SavingsContribution::sole();
    $journal = JournalEntry::where('idempotency_key', 'savings.interest_credit:'.$contribution->id)->sole();

    expect($contribution->type)->toBe('interest')
        ->and((float) $contribution->amount)->toBe(12.0)
        ->and((float) $account->fresh()->balance)->toBe(1212.0)
        ->and(acc06Line($journal, '5200')->type)->toBe('debit')
        ->and(acc06Line($journal, '2100')->type)->toBe('credit');

    $this->artisan('savings:credit-interest', ['period' => '2026-10'])->assertSuccessful();

    expect(SavingsContribution::count())->toBe(1)
        ->and((float) $account->fresh()->balance)->toBe(1212.0);
});
