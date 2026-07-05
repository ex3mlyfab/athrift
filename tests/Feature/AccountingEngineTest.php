<?php

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use App\Models\Supplier;
use App\Models\User;
use Athrift\Accounting\Application\Services\AccountingService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('can post a balanced journal entry', function () {
    $service = new AccountingService;

    $account1 = Account::create(['code' => 'TEST1', 'name' => 'Asset', 'type' => 'asset']);
    $account2 = Account::create(['code' => 'TEST2', 'name' => 'Liability', 'type' => 'liability']);

    $journal = JournalEntry::create([
        'reference' => 'JRN-001',
        'description' => 'Test Journal',
        'transaction_date' => now()->toDateString(),
        'status' => 'draft',
    ]);

    $journal->lines()->create([
        'account_id' => $account1->id,
        'type' => 'debit',
        'amount' => 1000,
        'recorded_at' => now(),
    ]);

    $journal->lines()->create([
        'account_id' => $account2->id,
        'type' => 'credit',
        'amount' => 1000,
        'recorded_at' => now(),
    ]);

    $service->postJournal($journal);

    $journal->refresh();
    expect($journal->status)->toBe('posted');
    expect($journal->posted_at)->not->toBeNull();

    foreach ($journal->lines as $line) {
        expect($line->recorded_at)->not->toBeNull();
    }
});

it('prevents posting an unbalanced journal entry', function () {
    $service = new AccountingService;

    $account1 = Account::create(['code' => 'TEST1', 'name' => 'Asset', 'type' => 'asset']);
    $account2 = Account::create(['code' => 'TEST2', 'name' => 'Liability', 'type' => 'liability']);

    $journal = JournalEntry::create([
        'reference' => 'JRN-002',
        'description' => 'Unbalanced Journal',
        'transaction_date' => now()->toDateString(),
        'status' => 'draft',
    ]);

    $journal->lines()->create([
        'account_id' => $account1->id,
        'type' => 'debit',
        'amount' => 1000,
        'recorded_at' => now(),
    ]);

    $journal->lines()->create([
        'account_id' => $account2->id,
        'type' => 'credit',
        'amount' => 500, // Unbalanced
        'recorded_at' => now(),
    ]);

    expect(fn () => $service->postJournal($journal))->toThrow(Exception::class);

    $journal->refresh();
    expect($journal->status)->toBe('draft');
});

it('can pay an approved voucher', function () {
    $service = new AccountingService;

    $user = User::create(['first_name' => 'Admin', 'last_name' => 'User', 'email' => 'admin@test.com', 'password' => 'password', 'type' => 'admin']);
    $supplier = Supplier::create(['name' => 'Test Supplier']);
    $expenseAccount = Account::create(['code' => 'EXP1', 'name' => 'Expense', 'type' => 'expense']);
    $cashAccount = Account::create(['code' => 'CASH1', 'name' => 'Bank', 'type' => 'asset']);

    $voucher = PaymentVoucher::create([
        'voucher_number' => 'PV-001',
        'supplier_id' => $supplier->id,
        'account_id' => $expenseAccount->id,
        'amount' => 5000,
        'currency' => 'NGN',
        'description' => 'Test Payment',
        'status' => 'approved',
        'prepared_by' => $user->id,
    ]);

    $service->payVoucher($voucher, $cashAccount->id);

    $voucher->refresh();
    expect($voucher->status)->toBe('paid');
    expect($voucher->paid_at)->not->toBeNull();

    // Verify journal entry was created
    $journal = JournalEntry::where('reference', 'PAY-PV-001')->first();
    expect($journal)->not->toBeNull();
    expect($journal->status)->toBe('posted');
    expect($journal->lines)->toHaveCount(2);
});
