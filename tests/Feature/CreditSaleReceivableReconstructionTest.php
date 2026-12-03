<?php

declare(strict_types=1);

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\ActivityLog;
use App\Models\JournalEntry;
use App\Models\MemberReceivable;
use App\Models\MemberReceivableAllocation;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\CreditSaleReceivableReconstructor;
use App\Services\EquityService;
use App\Services\MemberReceivableService;
use App\Services\ReconciliationService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function csrrLegacySale(User $member, string $amount = '2000.00'): Sale
{
    $sale = Sale::create([
        'member_id' => $member->id,
        'sale_type' => 'CREDIT',
        'payment_status' => 'pending',
        'total_amount' => $amount,
        'status' => 'completed',
        'sale_date' => now(),
    ]);

    app(AccountingService::class)->recordSale($sale, 0.0);

    MemberReceivable::query()
        ->where('type', MemberReceivable::TYPE_CREDIT_SALE)
        ->where('source_id', $sale->id)
        ->delete();

    return $sale->refresh();
}

function csrrSettlement(Sale $sale, string $amount, string $status = 'confirmed'): SalePayment
{
    $payment = SalePayment::create([
        'sale_id' => $sale->id,
        'method' => 'cash',
        'amount' => $amount,
        'status' => $status,
        'idempotency_key' => 'payment:'.$sale->id,
        'confirmed_at' => now(),
    ]);

    app(AccountingService::class)->recordCreditSettlement($payment);

    return $payment->refresh();
}

function csrrReturn(Sale $sale, string $amount): SaleReturn
{
    $return = SaleReturn::create([
        'sale_id' => $sale->id,
        'return_no' => 'RET-'.substr($sale->id, -8),
        'reason' => 'Legacy credit note',
        'status' => 'completed',
        'refund_method' => 'credit_note',
        'refund_amount' => $amount,
    ]);

    $key = 'sale.return:'.$sale->id.':return:'.$return->id;

    app(LedgerService::class)->post(new JournalPayload(
        date: now(),
        memo: 'Legacy credit note',
        lines: [
            JournalLine::debit('revenue.sales', $amount, $sale->member_id, 'Legacy credit note'),
            JournalLine::credit('receivable.members', $amount, $sale->member_id, 'Legacy credit note'),
        ],
        idempotencyKey: $key,
        source: $return,
    ));

    return $return;
}

function csrrSaleReceivable(Sale $sale): MemberReceivable
{
    return MemberReceivable::query()
        ->where('type', MemberReceivable::TYPE_CREDIT_SALE)
        ->where('source_id', $sale->id)
        ->sole();
}

it('previews an unpaid legacy sale without writing anything by default', function () {
    $member = User::factory()->create();
    $sale = csrrLegacySale($member);

    $this->artisan('athrift:reconstruct-credit-sale-receivables')
        ->expectsOutputToContain('Dry run complete: 1 ready, 0 skipped, 0 conflicts.')
        ->assertSuccessful();

    expect(MemberReceivable::count())->toBe(0)
        ->and(ActivityLog::count())->toBe(0)
        ->and(app(CreditSaleReceivableReconstructor::class)->inspect($sale))->toMatchArray([
            'status' => 'ready',
            'charge_kobo' => 200000,
            'settled_kobo' => 0,
            'outstanding_kobo' => 200000,
            'reclassify_kobo' => 200000,
            'gap_kobo' => 200000,
        ]);
});

it('reconstructs an unpaid sale from the control gap and remains idempotent', function () {
    $member = User::factory()->create();
    $sale = csrrLegacySale($member);

    $this->artisan('athrift:reconstruct-credit-sale-receivables', ['--apply' => true])
        ->expectsOutputToContain('Reconstruction complete: 1 applied, 0 skipped, 0 conflicts.')
        ->assertSuccessful();

    $receivable = csrrSaleReceivable($sale);

    expect($receivable->amountKobo())->toBe(200000)
        ->and($receivable->settledKobo())->toBe(0)
        ->and($receivable->outstandingKobo())->toBe(200000)
        ->and($receivable->status)->toBe(MemberReceivable::STATUS_OPEN)
        ->and($receivable->idempotency_key)->toBe('receivable.credit_sale:'.$sale->id)
        ->and($receivable->description)->toContain('Reconstructed legacy credit sale')
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([])
        ->and(ActivityLog::where('action', 'member_receivable.reconstructed')->count())->toBe(1);

    $this->artisan('athrift:reconstruct-credit-sale-receivables', ['--apply' => true])
        ->expectsOutputToContain('No missing sale-level receivables were found.')
        ->assertSuccessful();

    expect(MemberReceivable::count())->toBe(1)
        ->and(ActivityLog::count())->toBe(1);

    $this->artisan('athrift:backfill-receivables')->assertSuccessful();

    expect((string) $receivable->fresh()->amount)->toBe('2000.00')
        ->and(MemberReceivable::query()->where('type', MemberReceivable::TYPE_OPENING)->count())->toBe(0);
});

it('reclassifies an aggregate opening balance instead of double counting it', function () {
    $member = User::factory()->create();
    $sale = csrrLegacySale($member);

    $this->artisan('athrift:backfill-receivables')->assertSuccessful();

    $opening = MemberReceivable::query()->where('type', MemberReceivable::TYPE_OPENING)->sole();

    expect($opening->amountKobo())->toBe(200000);

    $this->artisan('athrift:reconstruct-credit-sale-receivables', ['--apply' => true])->assertSuccessful();

    expect($opening->fresh()->amountKobo())->toBe(0)
        ->and($opening->fresh()->outstandingKobo())->toBe(0)
        ->and($opening->fresh()->status)->toBe(MemberReceivable::STATUS_SETTLED)
        ->and(csrrSaleReceivable($sale)->outstandingKobo())->toBe(200000)
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('moves part-paid allocations off an opening row without changing their idempotency keys', function () {
    $member = User::factory()->create();
    $sale = csrrLegacySale($member);

    $this->artisan('athrift:backfill-receivables')->assertSuccessful();

    $opening = MemberReceivable::query()->where('type', MemberReceivable::TYPE_OPENING)->sole();
    $payment = csrrSettlement($sale, '500.00');
    $allocation = MemberReceivableAllocation::sole();

    expect($allocation->member_receivable_id)->toBe($opening->id)
        ->and($opening->fresh()->settledKobo())->toBe(50000);

    $this->artisan('athrift:reconstruct-credit-sale-receivables', ['--apply' => true])->assertSuccessful();

    $receivable = csrrSaleReceivable($sale);

    expect($receivable->amountKobo())->toBe(200000)
        ->and($receivable->settledKobo())->toBe(50000)
        ->and($receivable->outstandingKobo())->toBe(150000)
        ->and($allocation->fresh()->member_receivable_id)->toBe($receivable->id)
        ->and($allocation->fresh()->source_id)->toBe($payment->id)
        ->and($allocation->fresh()->idempotency_key)->toBe('receivable.alloc:'.$opening->id.':settlement:'.$payment->id)
        ->and($opening->fresh()->amountKobo())->toBe(0)
        ->and($opening->fresh()->settledKobo())->toBe(0)
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('uses posted settlement evidence even when the payment was later refunded', function () {
    $member = User::factory()->create();
    $sale = csrrLegacySale($member);
    $payment = csrrSettlement($sale, '2000.00');

    $payment->update(['status' => 'refunded']);

    $this->artisan('athrift:reconstruct-credit-sale-receivables', ['--apply' => true])->assertSuccessful();

    $receivable = csrrSaleReceivable($sale);
    $allocation = MemberReceivableAllocation::sole();

    expect($receivable->settledKobo())->toBe(200000)
        ->and($receivable->outstandingKobo())->toBe(0)
        ->and($receivable->status)->toBe(MemberReceivable::STATUS_SETTLED)
        ->and($receivable->settled_at)->not->toBeNull()
        ->and($allocation->type)->toBe(MemberReceivableAllocation::TYPE_SETTLEMENT)
        ->and($allocation->source_id)->toBe($payment->id)
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('reconstructs settlement and return allocations from their journals', function () {
    $member = User::factory()->create();
    $sale = csrrLegacySale($member);
    $payment = csrrSettlement($sale, '500.00');
    $return = csrrReturn($sale, '1000.00');

    $this->artisan('athrift:reconstruct-credit-sale-receivables', ['--apply' => true])->assertSuccessful();

    $receivable = csrrSaleReceivable($sale);
    $settlement = MemberReceivableAllocation::query()->where('type', MemberReceivableAllocation::TYPE_SETTLEMENT)->sole();
    $returnAllocation = MemberReceivableAllocation::query()->where('type', MemberReceivableAllocation::TYPE_RETURN)->sole();

    expect($receivable->settledKobo())->toBe(150000)
        ->and($receivable->outstandingKobo())->toBe(50000)
        ->and($settlement->source_id)->toBe($payment->id)
        ->and($returnAllocation->source_id)->toBe('sale.return:'.$sale->id.':return:'.$return->id)
        ->and(MemberReceivableAllocation::where('member_receivable_id', $receivable->id)->sum('amount'))->toEqual(1500.0)
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('leaves unrelated registered charges untouched while reducing opening balances', function () {
    $member = User::factory()->create();
    $sale = csrrLegacySale($member);
    app(EquityService::class)->chargeFine($member->id, 500, 'CSRR-FINE');

    $fine = MemberReceivable::query()->where('type', MemberReceivable::TYPE_FINE)->sole();

    $this->artisan('athrift:backfill-receivables')->assertSuccessful();
    $this->artisan('athrift:reconstruct-credit-sale-receivables', ['--apply' => true])->assertSuccessful();

    expect($fine->fresh()->amountKobo())->toBe(50000)
        ->and($fine->fresh()->outstandingKobo())->toBe(50000)
        ->and(MemberReceivable::query()->where('type', MemberReceivable::TYPE_OPENING)->sole()->amountKobo())->toBe(0)
        ->and(csrrSaleReceivable($sale)->outstandingKobo())->toBe(200000)
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('aborts apply preflight without writes when any selected sale has a reversed journal', function () {
    $readyMember = User::factory()->create();
    $readySale = csrrLegacySale($readyMember);
    $conflictMember = User::factory()->create();
    $conflictSale = csrrLegacySale($conflictMember);

    $journal = JournalEntry::query()->where('idempotency_key', 'sale:'.$conflictSale->id)->sole();
    app(LedgerService::class)->reverse($journal, 'Legacy correction required');

    $this->artisan('athrift:reconstruct-credit-sale-receivables', ['--apply' => true])
        ->expectsOutputToContain('Preflight found conflicts. No sales were changed.')
        ->assertExitCode(1);

    expect(MemberReceivable::count())->toBe(0)
        ->and(ActivityLog::count())->toBe(0)
        ->and(MemberReceivable::where('type', MemberReceivable::TYPE_CREDIT_SALE)->count())->toBe(0);
});

it('limits apply mode to the requested sale', function () {
    $firstMember = User::factory()->create();
    $firstSale = csrrLegacySale($firstMember);
    $secondMember = User::factory()->create();
    csrrLegacySale($secondMember);

    $this->artisan('athrift:reconstruct-credit-sale-receivables', [
        '--sale' => $firstSale->id,
        '--apply' => true,
    ])->assertSuccessful();

    expect(csrrSaleReceivable($firstSale)->outstandingKobo())->toBe(200000)
        ->and(MemberReceivable::where('user_id', $secondMember->id)->count())->toBe(0);
});

it('refuses allocation evidence that exceeds its ledger credit', function () {
    $member = User::factory()->create();
    $sale = csrrLegacySale($member);
    $payment = csrrSettlement($sale, '500.00');

    MemberReceivable::factory()->create([
        'user_id' => $member->id,
        'type' => MemberReceivable::TYPE_FINE,
        'amount' => 600,
        'settled_amount' => 600,
        'status' => MemberReceivable::STATUS_SETTLED,
    ]);

    MemberReceivableAllocation::factory()->create([
        'member_receivable_id' => MemberReceivable::where('type', MemberReceivable::TYPE_FINE)->sole()->id,
        'type' => MemberReceivableAllocation::TYPE_SETTLEMENT,
        'source_id' => $payment->id,
        'amount' => 600,
    ]);

    $plan = app(CreditSaleReceivableReconstructor::class)->inspect($sale);

    expect($plan['status'])->toBe('conflict')
        ->and($plan['message'])->toContain('Existing allocations exceed a posted sale credit.')
        ->and(MemberReceivable::where('type', MemberReceivable::TYPE_CREDIT_SALE)->count())->toBe(0);
});

it('uses the remaining control gap when opening capacity is insufficient', function () {
    $member = User::factory()->create();
    $sale = csrrLegacySale($member);
    $opening = app(MemberReceivableService::class)->chargeOpeningBalance($member->id, 100000);
    csrrSettlement($sale, '500.00');

    expect($opening->fresh()->settledKobo())->toBe(50000)
        ->and(app(CreditSaleReceivableReconstructor::class)->inspect($sale))->toMatchArray([
            'status' => 'ready',
            'reclassify_kobo' => 200000,
            'opening_capacity_kobo' => 100000,
            'gap_kobo' => 100000,
        ]);

    $this->artisan('athrift:reconstruct-credit-sale-receivables', ['--apply' => true])->assertSuccessful();

    $audit = ActivityLog::where('action', 'member_receivable.reconstructed')->sole();

    expect($opening->fresh()->amountKobo())->toBe(0)
        ->and(csrrSaleReceivable($sale)->outstandingKobo())->toBe(150000)
        ->and($audit->new_values['opening_reduced_kobo'])->toBe(100000)
        ->and($audit->new_values['gap_consumed_kobo'])->toBe(100000)
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('moves split settlement allocations from multiple legacy rows onto the sale', function () {
    $member = User::factory()->create();
    $sale = csrrLegacySale($member);
    $opening = app(MemberReceivableService::class)->chargeOpeningBalance($member->id, 100000);
    $opening->update(['issued_at' => now()->subDay()]);
    app(EquityService::class)->chargeFine($member->id, 1000, 'CSRR-SPLIT-FINE');
    $fine = MemberReceivable::where('type', MemberReceivable::TYPE_FINE)->sole();
    $payment = csrrSettlement($sale, '2000.00');

    expect(MemberReceivableAllocation::where('source_id', $payment->id)->count())->toBe(2);

    $this->artisan('athrift:reconstruct-credit-sale-receivables', ['--apply' => true])->assertSuccessful();

    $receivable = csrrSaleReceivable($sale);

    expect($receivable->settledKobo())->toBe(200000)
        ->and($receivable->outstandingKobo())->toBe(0)
        ->and(MemberReceivableAllocation::where('member_receivable_id', $receivable->id)->count())->toBe(2)
        ->and($opening->fresh()->amountKobo())->toBe(0)
        ->and($fine->fresh()->outstandingKobo())->toBe(100000)
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('skips sales without a posted sale charge', function () {
    $member = User::factory()->create();
    $sale = Sale::create([
        'member_id' => $member->id,
        'sale_type' => 'CREDIT',
        'payment_status' => 'pending',
        'total_amount' => '2000.00',
        'status' => 'completed',
        'sale_date' => now(),
    ]);

    $this->artisan('athrift:reconstruct-credit-sale-receivables', ['--apply' => true])
        ->expectsOutputToContain('No posted receivable charge exists for this sale.')
        ->assertSuccessful();

    expect(MemberReceivable::count())->toBe(0)
        ->and(ActivityLog::count())->toBe(0);
});

it('skips sales that already have a sale-level register row', function () {
    $member = User::factory()->create();
    $sale = Sale::create([
        'member_id' => $member->id,
        'sale_type' => 'CREDIT',
        'payment_status' => 'pending',
        'total_amount' => '2000.00',
        'status' => 'completed',
        'sale_date' => now(),
    ]);

    app(AccountingService::class)->recordSale($sale, 0.0);
    $receivable = csrrSaleReceivable($sale);

    $this->artisan('athrift:reconstruct-credit-sale-receivables', ['--apply' => true])
        ->expectsOutputToContain('No missing sale-level receivables were found.')
        ->assertSuccessful();

    expect(MemberReceivable::count())->toBe(1)
        ->and($receivable->fresh()->description)->not->toContain('Reconstructed')
        ->and(ActivityLog::count())->toBe(0);
});
