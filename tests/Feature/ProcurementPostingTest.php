<?php

use App\Models\Account;
use App\Models\AccountMapping;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\PaymentVoucher;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\PettyCashService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
    Gate::before(fn () => true);
});

function acc08Admin(): User
{
    return User::factory()->admin()->create();
}

function acc08Line(JournalEntry $journal, string $code): ?LedgerLine
{
    $accountId = Account::where('code', $code)->value('id');

    return $journal->lines->firstWhere('account_id', $accountId);
}

it('records a received bill against its purpose and posts supplier payables', function () {
    $admin = acc08Admin();
    $supplier = Supplier::create(['name' => 'Accommodation Vendor']);

    $this->actingAs($admin, 'admin')->post('/admin/accounting/bills', [
        'supplier_id' => $supplier->id,
        'issue_date' => today()->toDateString(),
        'due_date' => today()->addWeek()->toDateString(),
        'amount' => 4500,
        'purpose' => 'expense.software',
        'notes' => 'Annual licence',
    ])->assertRedirect(route('admin.accounting.bills.index'));

    $bill = Invoice::sole();
    $journal = JournalEntry::where('idempotency_key', 'bill.received:'.$bill->id)->firstOrFail();

    expect($bill->status)->toBe('sent')
        ->and($bill->purpose)->toBe('expense.software')
        ->and(acc08Line($journal, '5500')->type)->toBe('debit')
        ->and((string) acc08Line($journal, '5500')->amount)->toBe('4500.0000')
        ->and(acc08Line($journal, '2000')->type)->toBe('credit');
});

it('does not double post a received bill', function () {
    $bill = Invoice::create([
        'reference' => 'BILL-08',
        'supplier_id' => Supplier::create(['name' => 'Vendor'])->id,
        'issue_date' => today(),
        'due_date' => today()->addWeek(),
        'amount' => 1000,
        'purpose' => 'expense.admin',
        'currency' => 'NGN',
        'status' => 'sent',
    ]);

    $service = app(AccountingService::class);
    $service->recordBillReceived($bill);
    $service->recordBillReceived($bill);

    expect(JournalEntry::where('idempotency_key', 'bill.received:'.$bill->id)->count())->toBe(1);
});

it('rolls back a bill when its purpose is not mapped', function () {
    $admin = acc08Admin();
    $supplier = Supplier::create(['name' => 'Vendor']);
    AccountMapping::where('purpose', 'expense.software')->delete();

    $this->actingAs($admin, 'admin')->post('/admin/accounting/bills', [
        'supplier_id' => $supplier->id,
        'issue_date' => today()->toDateString(),
        'due_date' => today()->addWeek()->toDateString(),
        'amount' => 900,
        'purpose' => 'expense.software',
    ])->assertSessionHasErrors('error');

    expect(Invoice::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0);
});

it('posts a supplier payment voucher against payables', function () {
    $admin = acc08Admin();
    $cash = Account::where('code', '1000')->firstOrFail();

    $voucher = PaymentVoucher::create([
        'voucher_number' => 'PV-08-1',
        'supplier_id' => Supplier::create(['name' => 'Vendor'])->id,
        'account_id' => $cash->id,
        'amount' => 5000,
        'currency' => 'NGN',
        'description' => 'Settle invoice',
        'status' => 'paid',
        'prepared_by' => $admin->id,
        'paid_at' => now(),
    ]);

    app(AccountingService::class)->recordPaymentVoucher($voucher);

    $journal = JournalEntry::where('idempotency_key', 'supplier.payment:'.$voucher->id)->firstOrFail();

    expect(acc08Line($journal, '2000')->type)->toBe('debit')
        ->and(acc08Line($journal, '1000')->type)->toBe('credit')
        ->and((string) acc08Line($journal, '1000')->amount)->toBe('5000.0000');
});

it('posts an expense voucher directly to the chosen expense purpose', function () {
    $admin = acc08Admin();
    $petty = Account::where('code', '1100')->firstOrFail();

    $this->actingAs($admin, 'admin')->post('/admin/accounting/vouchers', [
        'expense_purpose' => 'expense.bank_charges',
        'account_id' => $petty->id,
        'amount' => 300,
        'description' => 'Monthly maintenance fee',
    ])->assertRedirect(route('admin.accounting.vouchers.index'));

    $voucher = PaymentVoucher::sole();
    $journal = JournalEntry::where('idempotency_key', 'voucher.expense:'.$voucher->id)->firstOrFail();

    expect($voucher->expense_purpose)->toBe('expense.bank_charges')
        ->and(acc08Line($journal, '5100')->type)->toBe('debit')
        ->and(acc08Line($journal, '1100')->type)->toBe('credit');
});

it('posts petty cash funding and expenses', function () {
    $service = app(PettyCashService::class);

    $service->fund(2000, 'Float top-up');
    $service->spend(700, 'expense.admin', 'Stationery');

    $funding = JournalEntry::where('idempotency_key', 'like', 'petty_cash.funding:%')->sole();
    $expense = JournalEntry::where('idempotency_key', 'like', 'petty_cash.expense:%')->sole();

    expect(acc08Line($funding, '1100')->type)->toBe('debit')
        ->and(acc08Line($funding, '1000')->type)->toBe('credit')
        ->and(acc08Line($expense, '5000')->type)->toBe('debit')
        ->and(acc08Line($expense, '1100')->type)->toBe('credit')
        ->and((string) acc08Line($expense, '1100')->amount)->toBe('700.0000');
});

it('rejects an unsupported petty cash purpose', function () {
    expect(fn () => app(PettyCashService::class)->spend(100, 'expense.cogs'))
        ->toThrow(InvalidArgumentException::class);
});
