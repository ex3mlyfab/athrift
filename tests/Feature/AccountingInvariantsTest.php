<?php

declare(strict_types=1);

use App\Accounting\Exceptions\ClosedPeriodException;
use App\Accounting\Exceptions\UnbalancedJournalException;
use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Commerce\MarketplaceReportService;
use App\Enums\BatchStatus;
use App\Models\Account;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\SavingsPlan;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Services\AccountingReportService;
use App\Services\LoanDisbursementService;
use App\Services\LoanServicingService;
use App\Services\SavingsService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();

    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function ops03Post(string $key, int $kobo = 250_000): JournalEntry
{
    return app(LedgerService::class)->post(new JournalPayload(
        date: now(),
        memo: 'Invariant posting '.$key,
        lines: [
            JournalLine::debit('cash.bank', $kobo),
            JournalLine::credit('savings.control', $kobo),
        ],
        idempotencyKey: $key,
    ));
}

function ops03Member(): User
{
    return User::factory()->create(['type' => 'member']);
}

function ops03SavingsAccount(User $member): UserSavingsAccount
{
    $plan = SavingsPlan::create([
        'name' => 'Invariant Plan '.uniqid(),
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    return UserSavingsAccount::create([
        'user_id' => $member->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => 0,
    ]);
}

it('1. keeps every journal entry debits equal to its credits', function () {
    ops03Post('ops03:balance:a', 250_000);

    app(LedgerService::class)->post(new JournalPayload(
        date: now(),
        memo: 'Revenue posting',
        lines: [
            JournalLine::debit('cash.bank', 100_000),
            JournalLine::credit('revenue.sales', 100_000),
        ],
        idempotencyKey: 'ops03:balance:b',
    ));

    $entries = JournalEntry::query()->with('lines')->get();

    expect($entries)->toHaveCount(2);

    foreach ($entries as $entry) {
        $debits = (float) $entry->lines->where('type', 'debit')->sum(fn (LedgerLine $line): float => (float) $line->amount);
        $credits = (float) $entry->lines->where('type', 'credit')->sum(fn (LedgerLine $line): float => (float) $line->amount);

        expect(round($debits, 4))->toBe(round($credits, 4));
    }
});

it('1b. refuses a deliberately unbalanced journal', function () {
    expect(fn () => app(LedgerService::class)->post(new JournalPayload(
        date: now(),
        memo: 'Deliberately unbalanced',
        lines: [
            JournalLine::debit('cash.bank', 100_000),
            JournalLine::credit('savings.control', 90_000),
        ],
        idempotencyKey: 'ops03:unbalanced',
    )))->toThrow(UnbalancedJournalException::class);

    expect(JournalEntry::count())->toBe(0)
        ->and(LedgerLine::count())->toBe(0);
});

it('2. never posts a line to a non-postable account', function () {
    ops03Post('ops03:postable:a');
    ops03Post('ops03:postable:b', 500_000);

    $offenders = LedgerLine::query()
        ->whereHas('journalEntry', fn ($journal) => $journal->onLedger())
        ->whereHas('account', fn ($account) => $account->where('is_postable', false))
        ->count();

    expect($offenders)->toBe(0)
        ->and(LedgerLine::query()->count())->toBe(4);
});

it('3. reversal nets to zero and leaves the original entry untouched', function () {
    $entry = ops03Post('ops03:reverse', 500_000);
    $originalSnapshot = $entry->fresh()->lines
        ->map(fn (LedgerLine $line): array => [
            'id' => $line->id,
            'account_id' => $line->account_id,
            'type' => $line->type,
            'amount' => (string) $line->amount,
        ])
        ->sortBy('id')
        ->values()
        ->all();

    $reversal = app(LedgerService::class)->reverse($entry->fresh(), 'Posted in error');

    $afterSnapshot = $entry->fresh()->lines
        ->map(fn (LedgerLine $line): array => [
            'id' => $line->id,
            'account_id' => $line->account_id,
            'type' => $line->type,
            'amount' => (string) $line->amount,
        ])
        ->sortBy('id')
        ->values()
        ->all();

    expect($entry->fresh()->status)->toBe('reversed')
        ->and($afterSnapshot)->toBe($originalSnapshot)
        ->and($reversal->status)->toBe('posted')
        ->and($reversal->reversal_of_id)->toBe($entry->id)
        ->and(app(LedgerService::class)->balance('cash.bank'))->toBe('0.00')
        ->and(app(LedgerService::class)->balance('savings.control'))->toBe('0.00');
});

it('4. replays the same idempotency key without creating anything', function () {
    $first = ops03Post('ops03:replay');
    $second = ops03Post('ops03:replay');

    expect($second->id)->toBe($first->id)
        ->and(JournalEntry::count())->toBe(1)
        ->and(LedgerLine::count())->toBe(2)
        ->and(app(LedgerService::class)->balance('cash.bank'))->toBe('2500.00');
});

it('5. rejects new postings into a closed period', function () {
    ops03Post('ops03:period:a');

    FiscalPeriod::query()->update(['status' => 'closed']);

    expect(fn () => ops03Post('ops03:period:b'))
        ->toThrow(ClosedPeriodException::class);

    expect(JournalEntry::count())->toBe(1);
});

it('6. reconciles the savings subledger with member account balances', function () {
    $service = app(SavingsService::class);

    $members = [ops03Member(), ops03Member()];
    $accounts = [ops03SavingsAccount($members[0]), ops03SavingsAccount($members[1])];

    $service->deposit($accounts[0], 1_500.50, 'ops03:savings:a', $members[0]->id);
    $service->deposit($accounts[1], 999.99, 'ops03:savings:b', $members[1]->id);

    $ledgerTotal = 0.0;

    foreach ($members as $index => $member) {
        $accountBalance = (float) $accounts[$index]->fresh()->balance;
        $ledgerBalance = app(LedgerService::class)->memberBalance($member->id, 'savings.control');

        expect($ledgerBalance)->toBe(number_format($accountBalance, 2, '.', ''));

        $ledgerTotal += $accountBalance;
    }

    expect(app(LedgerService::class)->balance('savings.control'))
        ->toBe(number_format($ledgerTotal, 2, '.', ''));
});

it('7. reconciles outstanding principal with the loan receivable control', function () {
    $product = LoanProduct::factory()->create(['processing_fee' => 0]);
    $admin = User::factory()->admin()->create();

    $loans = [
        Loan::factory()->create([
            'user_id' => ops03Member()->id,
            'loan_product_id' => $product->id,
            'principal_amount' => 12_000,
            'status' => 'approved',
            'balance' => 13_200,
        ]),
        Loan::factory()->create([
            'user_id' => ops03Member()->id,
            'loan_product_id' => $product->id,
            'principal_amount' => 8_000,
            'status' => 'approved',
            'balance' => 8_800,
        ]),
    ];

    foreach ($loans as $loan) {
        app(LoanDisbursementService::class)->disburse($loan, $admin);
    }

    // loan.balance includes future interest; only principal sits in receivable.
    $outstandingPrincipal = array_sum(array_map(
        fn (Loan $loan): float => app(LoanServicingService::class)->outstandingPrincipal($loan->fresh()),
        $loans,
    ));

    expect(app(LedgerService::class)->balance('loan.receivable'))
        ->toBe(number_format($outstandingPrincipal, 2, '.', ''))
        ->and($outstandingPrincipal)->toBe(20_000.0);
});

it('8. reconciles inventory valuation with the inventory control', function () {
    $product = Product::factory()->create(['is_inventory_tracked' => true]);

    ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => 10,
        'quantity_current' => 10,
        'unit_cost' => 500,
        'status' => BatchStatus::Active,
    ]);

    app(LedgerService::class)->post(new JournalPayload(
        date: now(),
        memo: 'Inventory purchase',
        lines: [
            JournalLine::debit('inventory', 500_000),
            JournalLine::credit('cash.bank', 500_000),
        ],
        idempotencyKey: 'ops03:inventory',
    ));

    $stock = app(MarketplaceReportService::class)->overview()['stock'];

    expect($stock['valuation'])->toBe(5000.0)
        ->and($stock['ledger'])->toBe(5000.0)
        ->and($stock['variance'])->toBe(0.0);
});

it('9. excludes draft and voided entries from financial reports', function () {
    ops03Post('ops03:reports:posted', 250_000);

    $cash = Account::where('code', '1000')->firstOrFail();

    foreach (['draft', 'voided'] as $status) {
        $entry = JournalEntry::create([
            'reference' => strtoupper($status).'-INVARIANT',
            'description' => ucfirst($status).' entry',
            'transaction_date' => now(),
            'status' => $status,
            'idempotency_key' => 'ops03:reports:'.$status,
        ]);

        LedgerLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $cash->id,
            'type' => 'debit',
            'amount' => 999_999,
            'currency' => 'NGN',
            'balance_after' => 999_999,
            'recorded_at' => now(),
        ]);
    }

    $reports = app(AccountingReportService::class);

    expect($reports->trialBalance()['totals']['debit'])->toBe('2500.00')
        ->and($reports->trialBalance()['totals']['credit'])->toBe('2500.00');

    $ledger = collect($reports->ledger(['limit' => 100]))->pluck('reference');

    expect($ledger)->not->toContain('DRAFT-INVARIANT', 'VOIDED-INVARIANT')
        ->and($ledger)->toHaveCount(2);
});

it('10. produces a balanced trial balance and balance sheet', function () {
    $product = LoanProduct::factory()->create(['processing_fee' => 50]);
    $admin = User::factory()->admin()->create();
    $member = ops03Member();

    $account = ops03SavingsAccount($member);
    app(SavingsService::class)->deposit($account, 5_000, 'ops03:reporting:savings', $member->id);

    $loan = Loan::factory()->create([
        'user_id' => $member->id,
        'loan_product_id' => $product->id,
        'principal_amount' => 3_000,
        'status' => 'approved',
        'balance' => 3_300,
    ]);

    app(LoanDisbursementService::class)->disburse($loan, $admin);

    $reports = app(AccountingReportService::class);
    $trial = $reports->trialBalance();
    $sheet = $reports->balanceSheet();

    expect((float) $trial['totals']['debit'])->toBe((float) $trial['totals']['credit'])
        ->and($sheet['balanced'])->toBeTrue()
        ->and((float) $sheet['total_assets'])->toBe((float) $sheet['total_liabilities_and_equity']);
});

it('11. reconciles supplier payable tags with the AP control account', function () {
    $suppliers = [Supplier::create(['name' => 'Invariant Supplier A']), Supplier::create(['name' => 'Invariant Supplier B'])];
    $ledger = app(LedgerService::class);

    foreach ($suppliers as $index => $supplier) {
        $amount = 1_000 + ($index * 500);
        $ledger->post(new JournalPayload(
            date: now(),
            memo: 'Supplier payable '.$supplier->name,
            lines: [
                JournalLine::debit('expense.admin', $amount, supplierId: $supplier->id),
                JournalLine::credit('payable.suppliers', $amount, supplierId: $supplier->id),
            ],
            idempotencyKey: 'ops03:supplier:'.$supplier->id,
        ));
    }

    $supplierTotal = array_sum(array_map(
        fn (Supplier $supplier): int => $ledger->supplierBalanceKobo($supplier->id, 'payable.suppliers'),
        $suppliers,
    ));

    expect($supplierTotal)->toBe(2_500)
        ->and(JournalLine::toKobo($ledger->balance('payable.suppliers')))->toBe($supplierTotal);
});

it('flags an injected unbalanced entry when recomputing the invariant', function () {
    ops03Post('ops03:injected:a');

    // Bypass the writer to simulate corruption, then recompute invariant 1.
    $cash = Account::where('code', '1000')->firstOrFail();
    $corrupt = JournalEntry::create([
        'reference' => 'CORRUPT-1',
        'description' => 'Corrupted entry',
        'transaction_date' => now(),
        'status' => 'posted',
        'idempotency_key' => 'ops03:corrupt',
    ]);

    LedgerLine::create([
        'journal_entry_id' => $corrupt->id,
        'account_id' => $cash->id,
        'type' => 'debit',
        'amount' => 123_456,
        'currency' => 'NGN',
        'balance_after' => 123_456,
        'recorded_at' => now(),
    ]);

    $imbalances = JournalEntry::query()
        ->with('lines')
        ->get()
        ->filter(function (JournalEntry $entry): bool {
            $debits = (float) $entry->lines->where('type', 'debit')->sum(fn (LedgerLine $line): float => (float) $line->amount);
            $credits = (float) $entry->lines->where('type', 'credit')->sum(fn (LedgerLine $line): float => (float) $line->amount);

            return round($debits, 4) !== round($credits, 4);
        })
        ->pluck('reference')
        ->all();

    expect($imbalances)->toBe(['CORRUPT-1']);
});
