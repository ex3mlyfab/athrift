<?php

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AccountingService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

it('posts a cash sale and its cost of goods sold', function () {
    $member = User::factory()->create();

    $sale = Sale::create([
        'member_id' => $member->id,
        'sale_type' => 'CASH',
        'total_amount' => 5000,
        'status' => 'completed',
        'sale_date' => now(),
    ]);

    app(AccountingService::class)->recordSale($sale, 3200);

    $saleEntry = JournalEntry::where('idempotency_key', 'sale:'.$sale->id)->sole();

    expect($saleEntry->status)->toBe('posted')
        ->and($saleEntry->lines()->where('type', 'debit')->sole()->account->code)->toBe('1000')
        ->and($saleEntry->lines()->where('type', 'credit')->sole()->account->code)->toBe('4300');

    $cogsEntry = JournalEntry::where('idempotency_key', 'sale:'.$sale->id.':cogs')->sole();

    expect($cogsEntry->lines()->where('type', 'debit')->sole()->account->code)->toBe('5300')
        ->and($cogsEntry->lines()->where('type', 'credit')->sole()->account->code)->toBe('1400');
});

it('debits loan receivable for an itemized loan sale', function () {
    $member = User::factory()->create();

    $sale = Sale::create([
        'member_id' => $member->id,
        'sale_type' => 'LOAN',
        'total_amount' => 7500,
        'status' => 'completed',
        'sale_date' => now(),
    ]);

    app(AccountingService::class)->recordSale($sale, 0);

    $journal = JournalEntry::where('idempotency_key', 'sale:'.$sale->id)->sole();

    expect($journal->lines()->where('type', 'debit')->sole()->account->code)->toBe('1300')
        ->and($journal->lines()->where('type', 'credit')->sole()->account->code)->toBe('4300');
});

it('does not double post a sale or its cost', function () {
    $sale = Sale::create([
        'sale_type' => 'CASH',
        'customer_name' => 'Walk-in',
        'total_amount' => 2000,
        'status' => 'completed',
        'sale_date' => now(),
    ]);

    $service = app(AccountingService::class);
    $service->recordSale($sale, 1200);
    $service->recordSale($sale, 1200);

    expect(JournalEntry::whereIn('idempotency_key', ['sale:'.$sale->id, 'sale:'.$sale->id.':cogs'])->count())->toBe(2);
});

it('posts a paid voucher against supplier payables', function () {
    $admin = User::factory()->admin()->create();
    $supplier = Supplier::create(['name' => 'Test Supplier']);
    $cash = Account::where('code', '1000')->firstOrFail();

    $voucher = PaymentVoucher::create([
        'voucher_number' => 'PV-001',
        'supplier_id' => $supplier->id,
        'account_id' => $cash->id,
        'amount' => 5000,
        'currency' => 'NGN',
        'description' => 'Test Payment',
        'status' => 'paid',
        'prepared_by' => $admin->id,
        'paid_at' => now(),
    ]);

    app(AccountingService::class)->recordPaymentVoucher($voucher);

    $journal = JournalEntry::where('idempotency_key', 'supplier.payment:'.$voucher->id)->sole();

    expect($journal->status)->toBe('posted')
        ->and($journal->lines)->toHaveCount(2)
        ->and($journal->lines()->where('type', 'debit')->sole()->account->code)->toBe('2000')
        ->and($journal->lines()->where('type', 'credit')->sole()->account->code)->toBe('1000');
});
