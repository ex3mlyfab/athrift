<?php

use App\Accounting\Exceptions\ClosedPeriodException;
use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Accounting\Exceptions\NonPostableAccountException;
use App\Accounting\Exceptions\UnbalancedJournalException;
use App\Accounting\Exceptions\UnmappedPurposeException;
use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\Account;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function ledgerTestMember(): User
{
    return User::factory()->create(['type' => 'member']);
}

function ledgerTestPayload(string $key, int $kobo = 250_000, ?User $member = null): JournalPayload
{
    return new JournalPayload(
        date: now(),
        memo: 'Test posting '.$key,
        lines: [
            JournalLine::debit('cash.bank', $kobo),
            JournalLine::credit('savings.control', $kobo, $member?->id),
        ],
        idempotencyKey: $key,
    );
}

it('posts a balanced journal and tracks running balances', function () {
    $ledger = app(LedgerService::class);
    $member = ledgerTestMember();

    $deposit = $ledger->post(ledgerTestPayload('savings.deposit:one', 250_000, $member));

    expect($deposit->status)->toBe('posted')
        ->and($deposit->reference)->toBe('JE-'.now()->format('Ym').'-000001')
        ->and($deposit->fiscal_period_id)->not->toBeNull()
        ->and($deposit->idempotency_key)->toBe('savings.deposit:one')
        ->and($deposit->lines)->toHaveCount(2);

    $cash = Account::where('code', '1000')->firstOrFail();
    $savings = Account::where('code', '2100')->firstOrFail();

    expect((string) $deposit->lines->firstWhere('account_id', $cash->id)->balance_after)->toBe('2500.0000')
        ->and((string) $deposit->lines->firstWhere('account_id', $savings->id)->balance_after)->toBe('2500.0000');

    $fee = $ledger->post(new JournalPayload(
        date: now(),
        memo: 'Processing fee',
        lines: [
            JournalLine::debit('cash.bank', '100.00'),
            JournalLine::credit('revenue.fees', '100.00'),
        ],
        idempotencyKey: 'fee:one',
    ));

    expect((string) $fee->lines->firstWhere('account_id', $cash->id)->balance_after)->toBe('2600.0000')
        ->and($fee->reference)->toBe('JE-'.now()->format('Ym').'-000002')
        ->and($ledger->balance('cash.bank'))->toBe('2600.00')
        ->and($ledger->balance('savings.control'))->toBe('2500.00')
        ->and($ledger->memberBalance($member->id, 'savings.control'))->toBe('2500.00');
});

it('returns the existing entry when an idempotency key is replayed', function () {
    $ledger = app(LedgerService::class);
    $payload = ledgerTestPayload('sale:replay');

    $first = $ledger->post($payload);
    $second = $ledger->post($payload);

    expect($second->id)->toBe($first->id)
        ->and(JournalEntry::count())->toBe(1)
        ->and(LedgerLine::count())->toBe(2);
});

it('records actor, source, and fiscal metadata', function () {
    $ledger = app(LedgerService::class);
    $admin = User::factory()->admin()->create();
    $member = ledgerTestMember();

    $entry = $ledger->post(new JournalPayload(
        date: now(),
        memo: 'Metadata posting',
        lines: [
            JournalLine::debit('cash.bank', 100_000, $member->id, 'Deposit'),
            JournalLine::credit('savings.control', 100_000, $member->id, 'Deposit'),
        ],
        idempotencyKey: 'meta:one',
        reference: 'CUSTOM-REF-1',
        source: $member,
        actorId: $admin->id,
    ));

    expect($entry->reference)->toBe('CUSTOM-REF-1')
        ->and($entry->posted_by)->toBe($admin->id)
        ->and($entry->created_by)->toBe($admin->id)
        ->and($entry->source_type)->toBe($member->getMorphClass())
        ->and($entry->source_id)->toBe($member->id)
        ->and($entry->fiscalPeriod->status)->toBe('open');
});

it('rejects postings when no open period covers the date', function () {
    FiscalPeriod::query()->update(['status' => 'closed']);

    $ledger = app(LedgerService::class);

    expect(fn () => $ledger->post(ledgerTestPayload('closed:one')))
        ->toThrow(ClosedPeriodException::class);

    expect(JournalEntry::count())->toBe(0)
        ->and(LedgerLine::count())->toBe(0);
});

it('rejects an explicitly supplied closed period', function () {
    $period = FiscalPeriod::query()->open()->firstOrFail();
    $period->update(['status' => 'closed']);

    $ledger = app(LedgerService::class);

    expect(fn () => $ledger->post(new JournalPayload(
        date: now(),
        memo: 'Explicit closed period',
        lines: [
            JournalLine::debit('cash.bank', 100_000),
            JournalLine::credit('savings.control', 100_000),
        ],
        idempotencyKey: 'closed:explicit',
        fiscalPeriodId: $period->id,
    )))->toThrow(ClosedPeriodException::class, 'is closed');
});

it('refuses inactive or control accounts', function () {
    $cash = Account::where('code', '1000')->firstOrFail();
    $ledger = app(LedgerService::class);

    $cash->update(['is_postable' => false]);

    expect(fn () => $ledger->post(ledgerTestPayload('control:account')))
        ->toThrow(NonPostableAccountException::class);

    $cash->update(['is_postable' => true, 'is_active' => false]);

    expect(fn () => $ledger->post(ledgerTestPayload('inactive:account')))
        ->toThrow(NonPostableAccountException::class);

    expect(JournalEntry::count())->toBe(0);
});

it('fails closed when a purpose has no mapping', function () {
    $ledger = app(LedgerService::class);

    expect(fn () => $ledger->post(new JournalPayload(
        date: now(),
        memo: 'Unmapped purpose',
        lines: [
            JournalLine::debit('cash.bank', 100_000),
            JournalLine::credit('purpose.not_seeded', 100_000),
        ],
        idempotencyKey: 'unmapped:one',
    )))->toThrow(UnmappedPurposeException::class);

    expect(JournalEntry::count())->toBe(0);
});

it('rejects unbalanced, zero, and float amounts before writing', function () {
    $ledger = app(LedgerService::class);

    expect(fn () => $ledger->post(new JournalPayload(
        date: now(),
        memo: 'Unbalanced',
        lines: [
            JournalLine::debit('cash.bank', 100_000),
            JournalLine::credit('savings.control', 99_999),
        ],
        idempotencyKey: 'unbalanced:one',
    )))->toThrow(UnbalancedJournalException::class);

    expect(fn () => JournalLine::debit('cash.bank', 0))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => JournalLine::credit('cash.bank', 10.0))
        ->toThrow(InvalidArgumentException::class);

    expect(JournalEntry::count())->toBe(0)
        ->and(LedgerLine::count())->toBe(0);
});

it('reverses a posted entry with a mirrored journal', function () {
    $ledger = app(LedgerService::class);
    $member = ledgerTestMember();
    $original = $ledger->post(ledgerTestPayload('deposit:reverse', 150_000, $member));

    $reversal = $ledger->reverse($original, 'Wrong member');

    $cash = Account::where('code', '1000')->firstOrFail();
    $savings = Account::where('code', '2100')->firstOrFail();

    expect($reversal->status)->toBe('posted')
        ->and($reversal->reference)->toBe('REV-'.now()->format('Ym').'-000001')
        ->and($reversal->reversal_of_id)->toBe($original->id)
        ->and($reversal->reversal_reason)->toBe('Wrong member')
        ->and($reversal->lines->firstWhere('account_id', $cash->id)->type)->toBe('credit')
        ->and($reversal->lines->firstWhere('account_id', $savings->id)->type)->toBe('debit')
        ->and($original->fresh()->status)->toBe('reversed');

    expect($ledger->balance('cash.bank'))->toBe('0.00')
        ->and($ledger->balance('savings.control'))->toBe('0.00')
        ->and($ledger->memberBalance($member->id, 'savings.control'))->toBe('0.00');

    expect(fn () => $ledger->reverse($original->fresh(), 'again'))
        ->toThrow(RuntimeException::class);
});

it('refuses to reverse a draft entry', function () {
    $entry = JournalEntry::create([
        'reference' => 'DRAFT-1',
        'description' => 'Draft entry',
        'transaction_date' => now()->toDateString(),
        'status' => 'draft',
    ]);

    expect(fn () => app(LedgerService::class)->reverse($entry, 'Nope'))
        ->toThrow(RuntimeException::class);
});

it('tags supplier postings and preserves the dimension through reversal', function () {
    $supplier = Supplier::create(['name' => 'Ledger Supplier']);
    $ledger = app(LedgerService::class);
    $entry = $ledger->post(new JournalPayload(
        date: now(),
        memo: 'Supplier receipt',
        lines: [
            JournalLine::debit('inventory', '1000.00', supplierId: $supplier->id),
            JournalLine::credit('payable.suppliers', '1000.00', supplierId: $supplier->id),
        ],
        idempotencyKey: 'supplier:dimension',
        source: $supplier,
    ));

    expect($entry->lines->pluck('supplier_id')->unique()->all())->toBe([$supplier->id])
        ->and($ledger->supplierBalance($supplier->id, 'payable.suppliers'))->toBe('1000.00');

    $reversal = $ledger->reverse($entry, 'Receipt cancelled');

    expect($reversal->lines->pluck('supplier_id')->unique()->all())->toBe([$supplier->id])
        ->and($ledger->supplierBalance($supplier->id, 'payable.suppliers'))->toBe('0.00');
});

it('rejects an idempotency key replay with a different payload', function () {
    $ledger = app(LedgerService::class);
    $ledger->post(ledgerTestPayload('supplier:conflict', 100_000));

    expect(fn () => $ledger->post(ledgerTestPayload('supplier:conflict', 200_000)))
        ->toThrow(IdempotencyConflictException::class);

    expect(JournalEntry::count())->toBe(1)
        ->and(LedgerLine::count())->toBe(2);
});

it('rounds decimal strings to kobo without binary floating point arithmetic', function () {
    expect(JournalLine::toKobo('0.0049'))->toBe(0)
        ->and(JournalLine::toKobo('0.0050'))->toBe(1)
        ->and(JournalLine::toKobo('123456789.1234'))->toBe(12345678912)
        ->and(fn () => JournalLine::toKobo(1.25))->toThrow(InvalidArgumentException::class);
});
