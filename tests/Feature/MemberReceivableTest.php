<?php

declare(strict_types=1);

use App\Accounting\LedgerService;
use App\Commerce\OrderService;
use App\Commerce\ReturnService;
use App\Enums\BatchStatus;
use App\Models\Loan;
use App\Models\MemberReceivable;
use App\Models\MemberReceivableAllocation;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Sale;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\EquityService;
use App\Services\LoanServicingService;
use App\Services\MemberReceivableService;
use App\Services\ReconciliationService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function mrAdmin(): User
{
    return User::factory()->admin()->create();
}

function mrCreditedSale(User $member, User $admin, float $price = 2000): Sale
{
    $product = Product::factory()->create([
        'price' => $price,
        'is_inventory_tracked' => true,
    ]);

    ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => 10,
        'quantity_current' => 10,
        'unit_cost' => $price / 2,
        'status' => BatchStatus::Active,
    ]);

    return app(OrderService::class)->placePosOrder(
        $member,
        [['product' => $product, 'quantity' => 1]],
        'CREDIT',
        ['actor' => $admin],
    );
}

function mrFulfilledCreditSale(User $member, User $admin, int $quantity = 2, float $price = 1000): Sale
{
    $product = Product::factory()->create([
        'price' => $price,
        'is_inventory_tracked' => true,
    ]);

    ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => 10,
        'quantity_current' => 10,
        'unit_cost' => $price / 2,
        'status' => BatchStatus::Active,
    ]);

    $sale = app(OrderService::class)->placePosOrder(
        $member,
        [['product' => $product, 'quantity' => $quantity]],
        'CREDIT',
        ['actor' => $admin],
    );

    app(OrderService::class)->markReady($sale, $admin);
    app(OrderService::class)->fulfil($sale, $admin);

    return $sale->refresh();
}

it('opens a receivable for a credit sale and reconciles it', function () {
    $member = User::factory()->create();
    $sale = mrCreditedSale($member, mrAdmin());

    $receivable = MemberReceivable::sole();

    expect($receivable->user_id)->toBe($member->id)
        ->and($receivable->type)->toBe(MemberReceivable::TYPE_CREDIT_SALE)
        ->and($receivable->source_id)->toBe($sale->id)
        ->and($receivable->status)->toBe(MemberReceivable::STATUS_OPEN)
        ->and($receivable->outstandingKobo())->toBe(200000)
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([])
        ->and(ReconciliationService::MODULES)->toContain('receivables');
});

it('allocates a confirmed settlement to the sale receivable', function () {
    $admin = mrAdmin();
    $member = User::factory()->create();
    $sale = mrCreditedSale($member, $admin);
    $payment = $sale->payments()->sole();

    app(OrderService::class)->confirmPayment($sale, $admin, 'CREDIT-REF-1');

    $receivable = MemberReceivable::sole();
    $allocation = MemberReceivableAllocation::sole();

    expect($receivable->status)->toBe(MemberReceivable::STATUS_SETTLED)
        ->and($receivable->outstandingKobo())->toBe(0)
        ->and((string) $receivable->settled_amount)->toBe('2000.00')
        ->and($receivable->settled_at)->not->toBeNull()
        ->and($allocation->member_receivable_id)->toBe($receivable->id)
        ->and($allocation->type)->toBe(MemberReceivableAllocation::TYPE_SETTLEMENT)
        ->and($allocation->source_id)->toBe($payment->id)
        ->and((string) $allocation->amount)->toBe('2000.00')
        ->and(app(LedgerService::class)->memberBalance((string) $member->id, 'receivable.members'))->toBe('0.00')
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('does not allocate the same settlement twice', function () {
    $admin = mrAdmin();
    $member = User::factory()->create();
    $sale = mrCreditedSale($member, $admin);
    $payment = $sale->payments()->sole();

    app(OrderService::class)->confirmPayment($sale, $admin, 'CREDIT-REF-1');
    app(AccountingService::class)->recordCreditSettlement($payment->fresh());

    expect(MemberReceivableAllocation::count())->toBe(1)
        ->and((string) MemberReceivable::sole()->settled_amount)->toBe('2000.00')
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('reduces the receivable when an unpaid credit sale is cancelled', function () {
    $admin = mrAdmin();
    $member = User::factory()->create();
    $sale = mrCreditedSale($member, $admin);

    app(OrderService::class)->cancel($sale, $admin, 'Member changed their mind.');

    $receivable = MemberReceivable::sole();
    $allocation = MemberReceivableAllocation::sole();

    expect($receivable->status)->toBe(MemberReceivable::STATUS_SETTLED)
        ->and($receivable->outstandingKobo())->toBe(0)
        ->and($allocation->type)->toBe(MemberReceivableAllocation::TYPE_RETURN)
        ->and((string) $allocation->amount)->toBe('2000.00')
        ->and(app(LedgerService::class)->memberBalance((string) $member->id, 'receivable.members'))->toBe('0.00')
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('never allocates a return to another charge when the sale receivable is missing', function () {
    $admin = mrAdmin();
    $member = User::factory()->create();
    $sale = mrCreditedSale($member, $admin);

    app(EquityService::class)->chargeFine($member->id, 500, 'MISSING-SALE-AR');
    $fine = MemberReceivable::where('type', MemberReceivable::TYPE_FINE)->sole();

    MemberReceivable::query()
        ->where('type', MemberReceivable::TYPE_CREDIT_SALE)
        ->where('source_id', $sale->id)
        ->delete();

    expect(fn () => app(MemberReceivableService::class)->applyReturn(
        $sale,
        2000,
        'legacy-return:'.$sale->id,
    ))->toThrow(DomainException::class, 'This credit sale has no open receivable register entry.')
        ->and($fine->fresh()->outstandingKobo())->toBe(50000)
        ->and(MemberReceivableAllocation::where('type', MemberReceivableAllocation::TYPE_RETURN)->count())->toBe(0);
});

it('never allocates a return above the sale receivable outstanding', function () {
    $admin = mrAdmin();
    $member = User::factory()->create();
    $sale = mrCreditedSale($member, $admin);

    app(EquityService::class)->chargeFine($member->id, 500, 'SALE-AR-CAP');
    $fine = MemberReceivable::where('type', MemberReceivable::TYPE_FINE)->sole();

    app(OrderService::class)->confirmPayment($sale->fresh(), $admin, 'SALE-AR-PART', 1500, 'sale-ar-part');

    expect(fn () => app(MemberReceivableService::class)->applyReturn(
        $sale->fresh(),
        1000,
        'over-sale-return:'.$sale->id,
    ))->toThrow(DomainException::class, 'A credit-note return cannot exceed the outstanding balance on the sale receivable.')
        ->and($fine->fresh()->outstandingKobo())->toBe(50000)
        ->and(MemberReceivableAllocation::where('type', MemberReceivableAllocation::TYPE_RETURN)->count())->toBe(0);
});

it('reduces the pending credit payment when a return is credited', function () {
    $admin = mrAdmin();
    $member = User::factory()->create();
    $sale = mrFulfilledCreditSale($member, $admin);
    $payment = $sale->payments()->sole();

    app(EquityService::class)->chargeFine($member->id, 500, 'FINE-MR-RETURN');

    $return = app(ReturnService::class)->request(
        $sale,
        [['sale_item_id' => $sale->items()->first()->id, 'quantity' => 1]],
        'Damaged item',
        $admin,
        'credit_note',
    );

    app(ReturnService::class)->approve($return, $admin);

    expect((string) $payment->fresh()->amount)->toBe('1000.00')
        ->and(MemberReceivable::where('type', MemberReceivable::TYPE_CREDIT_SALE)->sole()->outstandingKobo())->toBe(100000);

    app(OrderService::class)->confirmPayment($sale->fresh(), $admin, 'CREDIT-REF-PARTIAL');

    $saleReceivable = MemberReceivable::where('type', MemberReceivable::TYPE_CREDIT_SALE)->sole();
    $fine = MemberReceivable::where('type', MemberReceivable::TYPE_FINE)->sole();

    expect($saleReceivable->outstandingKobo())->toBe(0)
        ->and($saleReceivable->settledKobo())->toBe(200000)
        ->and($fine->outstandingKobo())->toBe(50000)
        ->and(MemberReceivableAllocation::count())->toBe(2)
        ->and(MemberReceivableAllocation::query()->where('member_receivable_id', $saleReceivable->id)->sum('amount'))->toEqual(2000.0)
        ->and(app(LedgerService::class)->memberBalance((string) $member->id, 'receivable.members'))->toBe('500.00')
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('leaves nothing to collect when an unpaid credit sale is fully returned', function () {
    $admin = mrAdmin();
    $member = User::factory()->create();
    $sale = mrFulfilledCreditSale($member, $admin);
    $payment = $sale->payments()->sole();

    $return = app(ReturnService::class)->request(
        $sale,
        [['sale_item_id' => $sale->items()->first()->id, 'quantity' => 2]],
        'Both items damaged',
        $admin,
        'credit_note',
    );

    app(ReturnService::class)->approve($return, $admin);

    expect((string) $payment->fresh()->amount)->toBe('0.00')
        ->and($payment->fresh()->status)->toBe('refunded')
        ->and(MemberReceivable::sole()->outstandingKobo())->toBe(0)
        ->and(fn () => app(OrderService::class)->confirmPayment($sale->fresh(), $admin))
        ->toThrow(DomainException::class)
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('settles a credit sale in parts and keeps the remainder collectible', function () {
    $admin = mrAdmin();
    $member = User::factory()->create();
    $sale = mrFulfilledCreditSale($member, $admin);
    $pending = $sale->payments()->where('status', 'pending')->sole();

    app(OrderService::class)->confirmPayment($sale->fresh(), $admin, 'PART-1', 500, 'partial-key-1');

    $receivable = MemberReceivable::sole();

    expect($sale->fresh()->payment_status)->toBe('partial')
        ->and((string) $pending->fresh()->amount)->toBe('1500.00')
        ->and($pending->fresh()->status)->toBe('pending')
        ->and($receivable->outstandingKobo())->toBe(150000)
        ->and((float) MemberReceivableAllocation::sole()->amount)->toBe(500.0)
        ->and(app(LedgerService::class)->balance('cash.bank'))->toBe('500.00')
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);

    app(OrderService::class)->confirmPayment($sale->fresh(), $admin, 'PART-1', 500, 'partial-key-1');

    expect(MemberReceivableAllocation::count())->toBe(1)
        ->and(app(LedgerService::class)->balance('cash.bank'))->toBe('500.00');

    app(OrderService::class)->confirmPayment($sale->fresh(), $admin, 'PART-2', 1500, 'partial-key-2');

    expect($sale->fresh()->payment_status)->toBe('paid')
        ->and($receivable->fresh()->outstandingKobo())->toBe(0)
        ->and(MemberReceivableAllocation::count())->toBe(2)
        ->and(app(LedgerService::class)->balance('cash.bank'))->toBe('2000.00')
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('rejects part payments above the balance, at zero, or on non-credit orders', function () {
    $admin = mrAdmin();
    $member = User::factory()->create();
    $sale = mrFulfilledCreditSale($member, $admin);

    expect(fn () => app(OrderService::class)->confirmPayment($sale->fresh(), $admin, null, 2500))
        ->toThrow(DomainException::class)
        ->and(fn () => app(OrderService::class)->confirmPayment($sale->fresh(), $admin, null, 0))
        ->toThrow(DomainException::class)
        ->and(MemberReceivableAllocation::count())->toBe(0)
        ->and(MemberReceivable::sole()->outstandingKobo())->toBe(200000);

    $product = Product::factory()->create([
        'price' => 500,
        'is_inventory_tracked' => true,
    ]);

    ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => 5,
        'quantity_current' => 5,
        'unit_cost' => 250,
        'status' => BatchStatus::Active,
    ]);

    $cashSale = app(OrderService::class)->placePosOrder(
        $member,
        [['product' => $product, 'quantity' => 1]],
        'CASH',
    );

    expect(fn () => app(OrderService::class)->confirmPayment($cashSale->fresh(), $admin, null, 100))
        ->toThrow(DomainException::class);
});

it('cancels a part-paid credit sale without refunding the uncollected credit', function () {
    $admin = mrAdmin();
    $member = User::factory()->create();
    $sale = mrCreditedSale($member, $admin);

    app(OrderService::class)->confirmPayment($sale->fresh(), $admin, 'PART-CANCEL', 500, 'part-cancel-1');

    expect(app(LedgerService::class)->balance('cash.bank'))->toBe('500.00');

    app(OrderService::class)->cancel($sale->fresh(), $admin, 'Member changed their mind.');

    $receivable = MemberReceivable::sole();

    expect($sale->fresh()->status)->toBe('cancelled')
        ->and($sale->fresh()->payment_status)->toBe('refunded')
        ->and($sale->fresh()->payments()->pluck('status')->unique()->all())->toBe(['refunded'])
        ->and($receivable->outstandingKobo())->toBe(0)
        ->and((string) $receivable->settled_amount)->toBe('2000.00')
        ->and(MemberReceivableAllocation::where('type', MemberReceivableAllocation::TYPE_RETURN)->sole()->amount)->toEqual(1500.0)
        ->and(app(LedgerService::class)->balance('cash.bank'))->toBe('0.00')
        ->and(app(LedgerService::class)->balance('revenue.sales'))->toBe('0.00')
        ->and(app(LedgerService::class)->memberBalance((string) $member->id, 'receivable.members'))->toBe('0.00')
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('refunds only the cash collected when a part-paid credit sale is refunded', function () {
    $admin = mrAdmin();
    $member = User::factory()->create();
    $sale = mrFulfilledCreditSale($member, $admin);

    app(OrderService::class)->confirmPayment($sale->fresh(), $admin, 'PART-REFUND', 500, 'part-refund-1');

    app(OrderService::class)->refund($sale->fresh(), $admin, 'Goods returned damaged.');

    $receivable = MemberReceivable::sole();

    expect($sale->fresh()->status)->toBe('refunded')
        ->and($sale->fresh()->payment_status)->toBe('refunded')
        ->and($sale->fresh()->payments()->pluck('status')->unique()->all())->toBe(['refunded'])
        ->and($receivable->outstandingKobo())->toBe(0)
        ->and((string) $receivable->settled_amount)->toBe('2000.00')
        ->and(MemberReceivableAllocation::where('type', MemberReceivableAllocation::TYPE_RETURN)->sole()->amount)->toEqual(1500.0)
        ->and(app(LedgerService::class)->balance('cash.bank'))->toBe('0.00')
        ->and(app(LedgerService::class)->balance('revenue.sales'))->toBe('0.00')
        ->and(app(LedgerService::class)->memberBalance((string) $member->id, 'receivable.members'))->toBe('0.00')
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('refunds the remainder of a part-paid credit sale after a partial return', function () {
    $admin = mrAdmin();
    $member = User::factory()->create();
    $sale = mrFulfilledCreditSale($member, $admin);

    app(OrderService::class)->confirmPayment($sale->fresh(), $admin, 'PART-RETURN', 500, 'part-return-1');

    $return = app(ReturnService::class)->request(
        $sale,
        [['sale_item_id' => $sale->items()->first()->id, 'quantity' => 1]],
        'One item damaged',
        $admin,
        'credit_note',
    );

    app(ReturnService::class)->approve($return, $admin);

    expect(MemberReceivable::sole()->outstandingKobo())->toBe(50000)
        ->and(app(LedgerService::class)->balance('cash.bank'))->toBe('500.00');

    app(OrderService::class)->refund($sale->fresh(), $admin, 'Refund the rest.');

    $receivable = MemberReceivable::sole();

    expect($sale->fresh()->status)->toBe('refunded')
        ->and($sale->fresh()->payment_status)->toBe('refunded')
        ->and($sale->fresh()->payments()->pluck('status')->unique()->all())->toBe(['refunded'])
        ->and($receivable->outstandingKobo())->toBe(0)
        ->and((string) $receivable->settled_amount)->toBe('2000.00')
        ->and(MemberReceivableAllocation::where('type', MemberReceivableAllocation::TYPE_RETURN)->sum('amount'))->toEqual(1500.0)
        ->and(app(LedgerService::class)->balance('cash.bank'))->toBe('0.00')
        ->and(app(LedgerService::class)->balance('revenue.sales'))->toBe('0.00')
        ->and(app(LedgerService::class)->memberBalance((string) $member->id, 'receivable.members'))->toBe('0.00')
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('registers an uncollected loan penalty as a receivable', function () {
    $member = User::factory()->create();
    $loan = Loan::factory()->create(['user_id' => $member->id, 'status' => 'active']);

    app(LoanServicingService::class)->chargePenalty($loan, 300, 'unpaid-penalty', mrAdmin());

    $receivable = MemberReceivable::where('type', MemberReceivable::TYPE_LOAN_PENALTY)->sole();

    expect($receivable->user_id)->toBe($member->id)
        ->and($receivable->outstandingKobo())->toBe(30000)
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('registers an uncollected fine as a receivable', function () {
    $member = User::factory()->create();

    app(EquityService::class)->chargeFine($member->id, 450, 'FINE-MR-1');

    $receivable = MemberReceivable::where('type', MemberReceivable::TYPE_FINE)->sole();

    expect($receivable->source_id)->toBe('FINE-MR-1')
        ->and($receivable->outstandingKobo())->toBe(45000)
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('reports a mismatch when the register and control account diverge', function () {
    MemberReceivable::factory()->create([
        'amount' => 150.25,
        'settled_amount' => 0,
    ]);

    $rows = app(ReconciliationService::class)->check('receivables');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['module'])->toBe('receivables')
        ->and($rows[0]['expected'])->toBe('150.25')
        ->and($rows[0]['actual'])->toBe('0.00')
        ->and($rows[0]['difference'])->toBe('-150.25');
});
