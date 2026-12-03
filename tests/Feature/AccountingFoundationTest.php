<?php

use App\Models\Account;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('has the ledger schema and an open fiscal period', function () {
    expect(Schema::hasColumns('fiscal_periods', ['name', 'starts_on', 'ends_on', 'status', 'closed_at', 'closed_by']))->toBeTrue()
        ->and(Schema::hasColumns('account_mappings', ['purpose', 'account_id']))->toBeTrue()
        ->and(Schema::hasColumns('journal_entries', ['source_type', 'source_id', 'idempotency_key', 'payload_hash', 'fiscal_period_id', 'posted_by', 'reversal_of_id', 'reversal_reason']))->toBeTrue()
        ->and(Schema::hasColumns('ledger_lines', ['member_id', 'supplier_id', 'memo']))->toBeTrue()
        ->and(Schema::hasColumns('invoices', ['idempotency_key', 'request_hash']))->toBeTrue()
        ->and(Schema::hasColumns('payment_vouchers', ['idempotency_key', 'request_hash']))->toBeTrue()
        ->and(FiscalPeriod::query()->open()->count())->toBeGreaterThanOrEqual(1);
});

it('seeds the canonical chart from the database seeder', function () {
    $this->seed(DatabaseSeeder::class);

    $accounts = Account::orderBy('code')->get();

    expect($accounts->count())->toBeGreaterThanOrEqual(25)
        ->and($accounts->pluck('code')->duplicates())->toBeEmpty()
        ->and($accounts->firstWhere('code', '1150')->type)->toBe('asset')
        ->and($accounts->firstWhere('code', '1500')->type)->toBe('asset')
        ->and($accounts->firstWhere('code', '2600')->type)->toBe('liability')
        ->and($accounts->firstWhere('code', '4500')->type)->toBe('revenue')
        ->and($accounts->firstWhere('code', '5700')->type)->toBe('expense');

    foreach ($accounts as $account) {
        $expected = in_array($account->type, ['liability', 'equity', 'revenue'], true) ? 'credit' : 'debit';

        expect($account->normal_balance)->toBe($expected)
            ->and($account->is_postable)->toBeTrue();
    }
});

it('refuses an account type change or deactivation while posted lines exist', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', 'admin@athrift.local')->firstOrFail();
    $cash = Account::where('code', '1000')->firstOrFail();
    $expense = Account::where('code', '5000')->firstOrFail();

    $journal = JournalEntry::create([
        'reference' => 'TEST-ACC-01',
        'description' => 'Foundation test entry',
        'transaction_date' => now()->toDateString(),
        'status' => 'posted',
        'posted_at' => now(),
    ]);

    $journal->lines()->create([
        'account_id' => $cash->id,
        'type' => 'debit',
        'amount' => '1000.0000',
        'currency' => 'NGN',
        'balance_after' => '1000.0000',
        'recorded_at' => now(),
    ]);

    $journal->lines()->create([
        'account_id' => $expense->id,
        'type' => 'credit',
        'amount' => '1000.0000',
        'currency' => 'NGN',
        'balance_after' => '-1000.0000',
        'recorded_at' => now(),
    ]);

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.accounting.accounts.update', $cash->id), ['type' => 'liability'])
        ->assertSessionHasErrors('type');

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.accounting.accounts.update', $cash->id), ['is_active' => false])
        ->assertSessionHasErrors('is_active');

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.accounting.accounts.update', $cash->id), ['name' => 'Cash at Bank'])
        ->assertSessionHasNoErrors();

    expect($cash->fresh()->name)->toBe('Cash at Bank');
});
