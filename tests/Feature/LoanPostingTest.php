<?php

use App\Accounting\LedgerService;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Services\LoanDisbursementService;
use App\Services\LoanRepaymentService;
use App\Services\LoanServicingService;
use App\Services\SavingsService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function acc07Member(): User
{
    return User::factory()->create(['type' => 'member']);
}

function acc07Line(JournalEntry $journal, string $code): ?LedgerLine
{
    $accountId = Account::where('code', $code)->value('id');

    return $journal->lines->firstWhere('account_id', $accountId);
}

function acc07ApprovedLoan(User $member, array $attributes = []): Loan
{
    return Loan::factory()->create(array_merge([
        'user_id' => $member->id,
        'loan_type' => 'cash',
        'principal_amount' => 12000,
        'interest_rate' => 10,
        'tenure_months' => 12,
        'total_interest' => 1200,
        'total_payable' => 13200,
        'balance' => 13200,
        'status' => 'approved',
    ], $attributes));
}

it('posts disbursement cash movement and a collected processing fee', function () {
    $member = acc07Member();
    $product = LoanProduct::factory()->create(['processing_fee' => 500]);
    $loan = acc07ApprovedLoan($member, ['loan_product_id' => $product->id]);
    $admin = User::factory()->admin()->create();

    app(LoanDisbursementService::class)->disburse($loan, $admin);

    $disbursement = JournalEntry::where('idempotency_key', 'loan.disbursement:'.$loan->id)->firstOrFail();
    $fee = JournalEntry::where('idempotency_key', 'loan.processing_fee:'.$loan->id)->firstOrFail();

    expect(acc07Line($disbursement, '1300')->type)->toBe('debit')
        ->and(acc07Line($disbursement, '1300')->member_id)->toBe($member->id)
        ->and((string) acc07Line($disbursement, '1300')->amount)->toBe('12000.0000')
        ->and(acc07Line($disbursement, '1000')->type)->toBe('credit')
        ->and(acc07Line($fee, '1000')->type)->toBe('debit')
        ->and((string) acc07Line($fee, '1000')->amount)->toBe('500.0000')
        ->and(acc07Line($fee, '4100')->type)->toBe('credit')
        ->and($loan->fresh()->status)->toBe('active');
});

it('credits sales revenue for an itemized disbursement and records an uncollected fee', function () {
    $member = acc07Member();
    $product = LoanProduct::factory()->create(['processing_fee' => 250]);
    $loan = acc07ApprovedLoan($member, [
        'loan_product_id' => $product->id,
        'loan_type' => 'itemized',
    ]);

    app(LoanDisbursementService::class)->disburse($loan, User::factory()->admin()->create());

    $disbursement = JournalEntry::where('idempotency_key', 'loan.disbursement:'.$loan->id)->firstOrFail();
    $fee = JournalEntry::where('idempotency_key', 'loan.processing_fee:'.$loan->id)->firstOrFail();

    expect(acc07Line($disbursement, '4300')->type)->toBe('credit')
        ->and(acc07Line($fee, '1200')->type)->toBe('debit')
        ->and(acc07Line($fee, '1200')->member_id)->toBe($member->id)
        ->and(acc07Line($fee, '4100')->type)->toBe('credit');
});

it('splits a repayment between principal and interest and keeps the receivable subledger at principal', function () {
    $member = acc07Member();
    $loan = acc07ApprovedLoan($member);
    $admin = User::factory()->admin()->create();

    app(LoanDisbursementService::class)->disburse($loan, $admin);

    /** @var LoanRepayment $repayment */
    $repayment = $loan->fresh()->repayments()->firstOrFail();

    app(LoanRepaymentService::class)->repay($repayment, $admin, 'bank_transfer');

    $journal = JournalEntry::where('idempotency_key', 'loan.repayment:'.$repayment->id)->firstOrFail();

    expect(acc07Line($journal, '1000')->type)->toBe('debit')
        ->and((string) acc07Line($journal, '1000')->amount)->toBe('1100.0000')
        ->and(acc07Line($journal, '1300')->type)->toBe('credit')
        ->and(acc07Line($journal, '1300')->member_id)->toBe($member->id)
        ->and((string) acc07Line($journal, '1300')->amount)->toBe('1000.0000')
        ->and(acc07Line($journal, '4000')->type)->toBe('credit')
        ->and((string) acc07Line($journal, '4000')->amount)->toBe('100.0000')
        ->and(app(LedgerService::class)->memberBalance($member->id, 'loan.receivable'))->toBe('11000.00')
        ->and(app(LoanServicingService::class)->outstandingPrincipal($loan->fresh()))->toBe(11000.0);
});

it('treats a TSCC repayment as a cash receipt', function () {
    $member = acc07Member();
    $loan = acc07ApprovedLoan($member);
    $admin = User::factory()->admin()->create();

    app(LoanDisbursementService::class)->disburse($loan, $admin);

    $repayment = $loan->fresh()->repayments()->firstOrFail();

    app(LoanRepaymentService::class)->repay($repayment, $admin, 'tscc');

    $journal = JournalEntry::where('idempotency_key', 'loan.repayment:'.$repayment->id)->firstOrFail();

    expect(acc07Line($journal, '1000')->type)->toBe('debit')
        ->and(acc07Line($journal, '2100'))->toBeNull()
        ->and((string) acc07Line($journal, '1300')->amount)->toBe('1000.0000')
        ->and((string) acc07Line($journal, '4000')->amount)->toBe('100.0000');
});

it('withdraws the savings subledger before applying a savings-funded repayment', function () {
    $member = acc07Member();
    $loan = acc07ApprovedLoan($member);
    $admin = User::factory()->admin()->create();

    app(LoanDisbursementService::class)->disburse($loan, $admin);

    $plan = SavingsPlan::create([
        'name' => 'Regular',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    $account = UserSavingsAccount::create([
        'user_id' => $member->id,
        'savings_plan_id' => $plan->id,
        'balance' => 0,
        'status' => 'active',
    ]);

    app(SavingsService::class)->deposit($account, 5000, 'seed:savings');

    $repayment = $loan->fresh()->repayments()->firstOrFail();

    app(LoanRepaymentService::class)->repay($repayment, $admin, 'savings');

    $journal = JournalEntry::where('idempotency_key', 'loan.repayment:'.$repayment->id)->firstOrFail();
    $withdrawal = JournalEntry::where('idempotency_key', 'like', 'savings.withdrawal:%')->firstOrFail();

    expect((float) $account->fresh()->balance)->toBe(3900.0)
        ->and(app(LedgerService::class)->memberBalance($member->id, 'savings.control'))->toBe('3900.00')
        ->and(acc07Line($withdrawal, '2100')->type)->toBe('debit')
        ->and(acc07Line($journal, '1000')->type)->toBe('debit')
        ->and((string) acc07Line($journal, '1300')->amount)->toBe('1000.0000')
        ->and((string) acc07Line($journal, '4000')->amount)->toBe('100.0000');
});

it('charges collected and uncollected penalties to fine revenue', function () {
    $member = acc07Member();
    $loan = acc07ApprovedLoan($member, ['status' => 'active']);
    $admin = User::factory()->admin()->create();
    $service = app(LoanServicingService::class);

    $service->chargePenalty($loan, 300, 'unpaid', $admin);
    $service->chargePenalty($loan, 200, 'paid', $admin, true);

    $unpaid = JournalEntry::where('idempotency_key', 'loan.penalty:'.$loan->id.':unpaid')->firstOrFail();
    $paid = JournalEntry::where('idempotency_key', 'loan.penalty:'.$loan->id.':paid')->firstOrFail();

    expect(acc07Line($unpaid, '1200')->type)->toBe('debit')
        ->and(acc07Line($unpaid, '1200')->member_id)->toBe($member->id)
        ->and(acc07Line($unpaid, '4200')->type)->toBe('credit')
        ->and(acc07Line($paid, '1000')->type)->toBe('debit')
        ->and(acc07Line($paid, '4200')->type)->toBe('credit');
});

it('writes off outstanding principal and allows later recoveries', function () {
    $member = acc07Member();
    $loan = acc07ApprovedLoan($member);
    $admin = User::factory()->admin()->create();
    $service = app(LoanServicingService::class);

    app(LoanDisbursementService::class)->disburse($loan, $admin);
    $repayment = $loan->fresh()->repayments()->firstOrFail();
    app(LoanRepaymentService::class)->repay($repayment, $admin);

    $entry = $service->writeOff($loan->fresh(), 'Member relocated', $admin);

    expect(acc07Line($entry, '5400')->type)->toBe('debit')
        ->and((string) acc07Line($entry, '5400')->amount)->toBe('11000.0000')
        ->and(acc07Line($entry, '1300')->type)->toBe('credit')
        ->and(acc07Line($entry, '1300')->member_id)->toBe($member->id)
        ->and($loan->fresh()->status)->toBe('written_off')
        ->and((float) $loan->fresh()->balance)->toBe(0.0)
        ->and(app(LedgerService::class)->memberBalance($member->id, 'loan.receivable'))->toBe('0.00');

    $recovery = $service->recordRecovery($loan->fresh(), 2000, 'first', $admin);

    expect(acc07Line($recovery, '1000')->type)->toBe('debit')
        ->and(acc07Line($recovery, '5400')->type)->toBe('credit')
        ->and((string) acc07Line($recovery, '5400')->amount)->toBe('2000.0000');
});

it('refuses to write off a loan that is not active', function () {
    $loan = acc07ApprovedLoan(acc07Member(), ['status' => 'pending']);

    expect(fn () => app(LoanServicingService::class)->writeOff($loan, 'Nope', User::factory()->admin()->create()))
        ->toThrow(DomainException::class, 'Only active or defaulted loans can be written off');
});

it('refuses a recovery for a loan that has not been written off', function () {
    $loan = acc07ApprovedLoan(acc07Member(), ['status' => 'active']);

    expect(fn () => app(LoanServicingService::class)->recordRecovery($loan, 100, 'early', User::factory()->admin()->create()))
        ->toThrow(DomainException::class, 'written-off loans');
});
