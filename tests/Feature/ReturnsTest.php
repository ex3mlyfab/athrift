<?php

use App\Accounting\LedgerService;
use App\Commerce\OrderService;
use App\Enums\BatchStatus;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\MemberReceivable;
use App\Models\MemberReceivableAllocation;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SavingsContribution;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Services\EquityService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function mkt07Admin(): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function mkt07Product(int $stock = 5): Product
{
    $product = Product::factory()->create([
        'price' => 2000,
        'is_inventory_tracked' => true,
    ]);

    ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => $stock,
        'quantity_current' => $stock,
        'unit_cost' => 1500,
        'status' => BatchStatus::Active,
    ]);

    return $product;
}

function mkt07FulfilledOrder(Product $product, int $quantity, ?User $member = null, string $saleType = 'CASH'): Sale
{
    $order = app(OrderService::class)->placePosOrder(
        $member,
        [['product' => $product, 'quantity' => $quantity]],
        $saleType,
        ['payment_method' => 'cash'],
    );

    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());

    app(OrderService::class)->markReady($order, $admin);
    app(OrderService::class)->fulfil($order, $admin);

    return $order->refresh();
}

function mkt07SavingsAccount(User $member, float $balance = 0): UserSavingsAccount
{
    $plan = SavingsPlan::create([
        'name' => 'Regular Savings',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
        'is_default' => true,
    ]);

    return UserSavingsAccount::create([
        'user_id' => $member->id,
        'savings_plan_id' => $plan->id,
        'balance' => $balance,
        'status' => 'active',
    ]);
}

function mkt07Lines(Sale $order, int $quantity): array
{
    return [['sale_item_id' => $order->items()->first()->id, 'quantity' => $quantity]];
}

function mkt07LoanOrder(Product $product, int $quantity, User $member, float $interestRate = 0): Sale
{
    mkt07SavingsAccount($member, 10000);

    $loanProduct = LoanProduct::factory()->create([
        'type' => 'itemized',
        'interest_rate' => $interestRate,
        'max_tenure_months' => 12,
        'max_amount' => 50000,
        'is_active' => true,
    ]);

    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());

    $order = app(OrderService::class)->placePosOrder(
        $member,
        [['product' => $product, 'quantity' => $quantity]],
        'LOAN',
        ['loan_product' => $loanProduct, 'tenure_months' => 6, 'actor' => $admin],
    );

    app(OrderService::class)->markReady($order, $admin);
    app(OrderService::class)->fulfil($order, $admin);

    return $order->refresh();
}

function mkt07Line(JournalEntry $journal, string $code): ?LedgerLine
{
    $accountId = Account::where('code', $code)->value('id');

    return $journal->lines->firstWhere('account_id', $accountId);
}

it('processes a full return that restocks, reverses revenue and refunds the order', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 2, $member);
    $admin = mkt07Admin();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Items arrived damaged',
        'refund_method' => 'cash',
        'items' => mkt07Lines($order, 2),
    ])->assertSessionHasNoErrors();

    $return = SaleReturn::sole();

    expect($return->status)->toBe('requested')
        ->and((float) $return->refund_amount)->toBe(4000.0)
        ->and($return->requested_by)->toBe($admin->id);

    $this->post(route('admin.commerce.returns.approve', $return))->assertSessionHasNoErrors();

    $return->refresh();
    $order->refresh();
    $revenue = JournalEntry::where('idempotency_key', 'sale.return:'.$order->id.':return:'.$return->id)->firstOrFail();
    $inventory = JournalEntry::where('idempotency_key', 'sale.return:'.$order->id.':return:'.$return->id.':inventory')->firstOrFail();

    expect($return->status)->toBe('completed')
        ->and($return->refund_method)->toBe('cash')
        ->and($return->approved_by)->toBe($admin->id)
        ->and($order->status)->toBe('refunded')
        ->and($order->payment_status)->toBe('refunded')
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe(5)
        ->and(mkt07Line($revenue, '4300')->type)->toBe('debit')
        ->and((string) mkt07Line($revenue, '4300')->amount)->toBe('4000.0000')
        ->and(mkt07Line($revenue, '1000')->type)->toBe('credit')
        ->and(mkt07Line($inventory, '1400')->type)->toBe('debit')
        ->and((string) mkt07Line($inventory, '1400')->amount)->toBe('3000.0000')
        ->and(mkt07Line($inventory, '5300')->type)->toBe('credit');
});

it('supports partial returns and refunds the order only when everything is back', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 3, $member);
    mkt07Admin();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'One item faulty',
        'refund_method' => 'cash',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasNoErrors();

    $first = SaleReturn::sole();
    $this->post(route('admin.commerce.returns.approve', $first))->assertSessionHasNoErrors();

    expect($order->fresh()->status)->toBe('fulfilled')
        ->and((float) $first->fresh()->refund_amount)->toBe(2000.0)
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe(3);

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Remaining items returned',
        'refund_method' => 'cash',
        'items' => mkt07Lines($order, 2),
    ])->assertSessionHasNoErrors();

    $second = SaleReturn::where('id', '!=', $first->id)->sole();
    $this->post(route('admin.commerce.returns.approve', $second))->assertSessionHasNoErrors();

    expect($order->fresh()->status)->toBe('refunded')
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe(5)
        ->and((float) SaleReturn::sum('refund_amount'))->toBe(6000.0);
});

it('rejects a return that exceeds the sold quantity', function () {
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 2);
    mkt07Admin();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Over return',
        'refund_method' => 'cash',
        'items' => mkt07Lines($order, 3),
    ])->assertSessionHasErrors('order');

    expect(SaleReturn::count())->toBe(0);
});

it('credits a savings account when the refund method is savings', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 2, $member);
    $account = mkt07SavingsAccount($member, 0);

    $admin = mkt07Admin();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Returned to savings',
        'refund_method' => 'savings',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasNoErrors();

    $return = SaleReturn::sole();
    $this->post(route('admin.commerce.returns.approve', $return))->assertSessionHasNoErrors();

    $reversal = JournalEntry::where('idempotency_key', 'sale.return:'.$order->id.':return:'.$return->id)->firstOrFail();

    expect((float) $account->fresh()->balance)->toBe(2000.0)
        ->and($return->fresh()->refund_method)->toBe('savings')
        ->and($return->fresh()->approved_by)->toBe($admin->id)
        ->and($reversal->lines->sum(fn ($line) => $line->type === 'debit' ? (float) $line->amount : 0))
        ->toEqual($reversal->lines->sum(fn ($line) => $line->type === 'credit' ? (float) $line->amount : 0));
});

it('rejects a savings refund request for an unpaid or part-paid credit sale', function (bool $partiallyPaid) {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 1, $member, 'CREDIT');
    $account = mkt07SavingsAccount($member);
    $admin = mkt07Admin();

    if ($partiallyPaid) {
        app(OrderService::class)->confirmPayment($order->fresh(), $admin, 'RET-SAVINGS-PART', 1000, 'ret-savings-part');
    }

    $stockBefore = $product->fresh()->batches()->sum('quantity_current');
    $receivable = MemberReceivable::where('source_id', $order->id)->sole();
    $settledBefore = (float) $receivable->settled_amount;

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Returned to savings',
        'refund_method' => 'savings',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasErrors([
        'order' => 'Unpaid or part-paid credit sales must be returned as a credit note, not credited to savings.',
    ]);

    expect(SaleReturn::count())->toBe(0)
        ->and((float) $account->fresh()->balance)->toBe(0.0)
        ->and(SavingsContribution::count())->toBe(0)
        ->and(MemberReceivableAllocation::where('type', MemberReceivableAllocation::TYPE_RETURN)->count())->toBe(0)
        ->and(JournalEntry::where('idempotency_key', 'like', 'sale.return:%')->exists())->toBeFalse()
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe($stockBefore)
        ->and((float) $receivable->fresh()->settled_amount)->toBe($settledBefore);
})->with([
    'unpaid' => false,
    'part paid' => true,
]);

it('rechecks the savings restriction before approving a credit return', function (bool $partiallyPaid) {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 2, $member, 'CREDIT');
    $account = mkt07SavingsAccount($member);
    $admin = mkt07Admin();

    if ($partiallyPaid) {
        app(OrderService::class)->confirmPayment($order->fresh(), $admin, 'RET-SAVINGS-APPROVE-PART', 1000, 'ret-savings-approve-part');
    }

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Returned to savings',
        'refund_method' => 'credit_note',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasNoErrors();

    $return = SaleReturn::sole();
    $return->update(['refund_method' => 'savings']);

    $stockBefore = $product->fresh()->batches()->sum('quantity_current');
    $receivable = MemberReceivable::where('source_id', $order->id)->sole();
    $settledBefore = (float) $receivable->settled_amount;
    $journalsBefore = JournalEntry::count();

    $this->post(route('admin.commerce.returns.approve', $return), [
        'refund_method' => 'savings',
    ])->assertSessionHasErrors([
        'return' => 'Unpaid or part-paid credit sales must be returned as a credit note, not credited to savings.',
    ]);

    expect($return->fresh()->status)->toBe('requested')
        ->and($return->fresh()->refund_method)->toBe('savings')
        ->and((float) $account->fresh()->balance)->toBe(0.0)
        ->and(SavingsContribution::count())->toBe(0)
        ->and(MemberReceivableAllocation::where('type', MemberReceivableAllocation::TYPE_RETURN)->count())->toBe(0)
        ->and(JournalEntry::count())->toBe($journalsBefore)
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe($stockBefore)
        ->and((float) $receivable->fresh()->settled_amount)->toBe($settledBefore);
})->with([
    'unpaid' => false,
    'part paid' => true,
]);

it('credits savings for a fully paid credit sale return', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 1, $member, 'CREDIT');
    $account = mkt07SavingsAccount($member);
    $admin = mkt07Admin();

    app(OrderService::class)->confirmPayment($order->fresh(), $admin, 'RET-SAVINGS-FULL', 2000, 'ret-savings-full');

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Returned to savings',
        'refund_method' => 'savings',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasNoErrors();

    $return = SaleReturn::sole();
    $this->post(route('admin.commerce.returns.approve', $return))->assertSessionHasNoErrors();

    $reversal = JournalEntry::where('idempotency_key', 'sale.return:'.$order->id.':return:'.$return->id)->firstOrFail();
    $contribution = SavingsContribution::sole();

    expect($return->fresh()->status)->toBe('completed')
        ->and($return->fresh()->refund_method)->toBe('savings')
        ->and((float) $contribution->amount)->toBe(2000.0)
        ->and($contribution->status)->toBe('completed')
        ->and((float) $account->fresh()->balance)->toBe(2000.0)
        ->and(mkt07Line($reversal, '1000')->type)->toBe('credit')
        ->and(MemberReceivableAllocation::where('type', MemberReceivableAllocation::TYPE_RETURN)->exists())->toBeFalse();
});

it('uses a credit note against the member receivable for credit sales', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 1, $member, 'CREDIT');
    mkt07Admin();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Item unsuitable',
        'refund_method' => 'credit_note',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasNoErrors();

    $return = SaleReturn::sole();
    $this->post(route('admin.commerce.returns.approve', $return))->assertSessionHasNoErrors();

    $journal = JournalEntry::where('idempotency_key', 'sale.return:'.$order->id.':return:'.$return->id)->firstOrFail();

    expect($return->fresh()->status)->toBe('completed')
        ->and(mkt07Line($journal, '4300')->type)->toBe('debit')
        ->and(mkt07Line($journal, '1200')->type)->toBe('credit')
        ->and(mkt07Line($journal, '1200')->member_id)->toBe($member->id);
});

it('rejects a credit-note request when a legacy sale has no receivable register row', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 1, $member, 'CREDIT');
    mkt07Admin();

    app(EquityService::class)->chargeFine($member->id, 500, 'LEGACY-RETURN-FINE');
    $fine = MemberReceivable::where('type', MemberReceivable::TYPE_FINE)->sole();

    MemberReceivable::query()
        ->where('type', MemberReceivable::TYPE_CREDIT_SALE)
        ->where('source_id', $order->id)
        ->delete();

    $stockBefore = $product->fresh()->batches()->sum('quantity_current');
    $journalsBefore = JournalEntry::count();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Legacy item returned',
        'refund_method' => 'credit_note',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasErrors([
        'order' => 'This credit sale has no receivable register entry. Reconcile it before processing a credit-note return.',
    ]);

    expect(SaleReturn::count())->toBe(0)
        ->and($fine->fresh()->outstandingKobo())->toBe(50000)
        ->and(MemberReceivableAllocation::where('type', MemberReceivableAllocation::TYPE_RETURN)->count())->toBe(0)
        ->and(JournalEntry::count())->toBe($journalsBefore)
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe($stockBefore);
});

it('rechecks the sale receivable before approving a credit-note return', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 1, $member, 'CREDIT');
    mkt07Admin();

    app(EquityService::class)->chargeFine($member->id, 500, 'LEGACY-APPROVE-FINE');
    $fine = MemberReceivable::where('type', MemberReceivable::TYPE_FINE)->sole();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Legacy item returned',
        'refund_method' => 'credit_note',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasNoErrors();

    $return = SaleReturn::sole();

    MemberReceivable::query()
        ->where('type', MemberReceivable::TYPE_CREDIT_SALE)
        ->where('source_id', $order->id)
        ->delete();

    $stockBefore = $product->fresh()->batches()->sum('quantity_current');
    $journalsBefore = JournalEntry::count();

    $this->post(route('admin.commerce.returns.approve', $return))->assertSessionHasErrors([
        'return' => 'This credit sale has no receivable register entry. Reconcile it before processing a credit-note return.',
    ]);

    expect($return->fresh()->status)->toBe('requested')
        ->and($fine->fresh()->outstandingKobo())->toBe(50000)
        ->and(MemberReceivableAllocation::where('type', MemberReceivableAllocation::TYPE_RETURN)->count())->toBe(0)
        ->and(JournalEntry::count())->toBe($journalsBefore)
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe($stockBefore);
});

it('refuses a credit-note return beyond the outstanding balance', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 2, $member, 'CREDIT');
    $admin = mkt07Admin();

    app(OrderService::class)->confirmPayment($order->fresh(), $admin, 'RET-PART-1', 1000, 'ret-part-1');

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Return everything',
        'refund_method' => 'credit_note',
        'items' => mkt07Lines($order, 2),
    ])->assertSessionHasErrors([
        'order' => 'A credit-note return cannot exceed the 3,000.00 still owed on this order.',
    ]);

    expect(SaleReturn::count())->toBe(0);
});

it('counts other requested returns against the outstanding balance', function () {
    $member = User::factory()->create();
    $product = mkt07Product(10);
    $order = mkt07FulfilledOrder($product, 3, $member, 'CREDIT');
    $admin = mkt07Admin();

    app(OrderService::class)->confirmPayment($order->fresh(), $admin, 'RET-PART-2', 1000, 'ret-part-2');

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Two units back',
        'refund_method' => 'credit_note',
        'items' => mkt07Lines($order, 2),
    ])->assertSessionHasNoErrors();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'One more unit',
        'refund_method' => 'credit_note',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasErrors([
        'order' => 'A credit-note return cannot exceed the 1,000.00 still owed on this order.',
    ]);

    expect(SaleReturn::where('status', 'requested')->count())->toBe(1);
});

it('refuses approving a credit return once the outstanding balance has fallen below it', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 2, $member, 'CREDIT');
    $admin = mkt07Admin();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'One unit back',
        'refund_method' => 'credit_note',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasNoErrors();

    $return = SaleReturn::sole();

    app(OrderService::class)->confirmPayment($order->fresh(), $admin, 'RET-PART-3', 2500, 'ret-part-3');

    $this->post(route('admin.commerce.returns.approve', $return))->assertSessionHasErrors([
        'return' => 'A credit-note return cannot exceed the 1,500.00 still owed on this order.',
    ]);

    expect($return->fresh()->status)->toBe('requested')
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe(3)
        ->and(JournalEntry::where('idempotency_key', 'sale.return:'.$order->id.':return:'.$return->id)->exists())->toBeFalse();
});

it('refunds a fully paid credit sale without the outstanding cap', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 1, $member, 'CREDIT');
    $admin = mkt07Admin();

    app(OrderService::class)->confirmPayment($order->fresh(), $admin, 'RET-FULL', 2000, 'ret-full');

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Item unsuitable',
        'refund_method' => 'credit_note',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasNoErrors();

    $return = SaleReturn::sole();
    $this->post(route('admin.commerce.returns.approve', $return))->assertSessionHasNoErrors();

    $journal = JournalEntry::where('idempotency_key', 'sale.return:'.$order->id.':return:'.$return->id)->firstOrFail();

    expect($return->fresh()->status)->toBe('completed')
        ->and(mkt07Line($journal, '1000')->type)->toBe('credit');
});

it('refuses a return after the return window closes', function () {
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 1);
    Sale::whereKey($order->id)->update(['fulfilled_at' => now()->subDays(10)]);
    mkt07Admin();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Late return',
        'refund_method' => 'cash',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasErrors('order');

    expect(SaleReturn::count())->toBe(0);
});

it('rejects a requested return without moving stock or posting entries', function () {
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 2);
    mkt07Admin();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Changed mind',
        'refund_method' => 'cash',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasNoErrors();

    $return = SaleReturn::sole();
    $stockAfterSale = $product->fresh()->batches()->sum('quantity_current');

    $this->post(route('admin.commerce.returns.reject', $return), ['note' => 'Outside policy'])->assertSessionHasNoErrors();

    expect($return->fresh()->status)->toBe('rejected')
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe($stockAfterSale)
        ->and(JournalEntry::where('idempotency_key', 'like', 'sale.return:%')->exists())->toBeFalse();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Second attempt',
        'refund_method' => 'cash',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasNoErrors();

    expect(SaleReturn::where('status', 'requested')->count())->toBe(1);
});

it('lets a member request a return on their own fulfilled order only', function () {
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 2, $member);

    $this->actingAs($outsider)
        ->post(route('portal.orders.returns.store', $order), [
            'reason' => 'Not mine',
            'items' => mkt07Lines($order, 1),
        ])
        ->assertForbidden();

    $this->actingAs($member)
        ->post(route('portal.orders.returns.store', $order), [
            'reason' => 'Arrived cracked',
            'items' => mkt07Lines($order, 1),
        ])
        ->assertRedirect(route('portal.orders.show', $order))
        ->assertSessionHasNoErrors();

    $return = SaleReturn::sole();

    expect($return->status)->toBe('requested')
        ->and($return->requested_by)->toBe($member->id)
        ->and($return->refund_method)->toBeNull();
});

it('reduces the linked loan when a loan-funded order is returned', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07LoanOrder($product, 2, $member);
    $loan = Loan::sole();
    mkt07Admin();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Wrong size',
        'refund_method' => 'loan',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasNoErrors();

    $return = SaleReturn::sole();
    $this->post(route('admin.commerce.returns.approve', $return))->assertSessionHasNoErrors();

    $journal = JournalEntry::where('idempotency_key', 'sale.return:'.$order->id.':return:'.$return->id)->firstOrFail();
    $repayment = LoanRepayment::where('idempotency_key', 'sale.return.loan:'.$return->id)->sole();

    expect((float) $loan->fresh()->balance)->toBe(2000.0)
        ->and($loan->fresh()->status)->toBe('active')
        ->and($repayment->status)->toBe('paid')
        ->and($repayment->payment_method)->toBe('Sale return')
        ->and((float) $repayment->principal_portion)->toBe(2000.0)
        ->and(mkt07Line($journal, '4300')->type)->toBe('debit')
        ->and(mkt07Line($journal, '1300')->type)->toBe('credit')
        ->and(mkt07Line($journal, '1300')->member_id)->toBe($member->id);
});

it('re-spreads the remaining schedule when a loan-funded order is returned', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07LoanOrder($product, 2, $member);
    $loan = Loan::sole();

    $dueDates = $loan->repayments()->orderBy('due_date')->pluck('due_date')->map->toDateTimeString()->all();

    mkt07Admin();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Wrong size',
        'refund_method' => 'loan',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasNoErrors();

    $return = SaleReturn::sole();
    $this->post(route('admin.commerce.returns.approve', $return))->assertSessionHasNoErrors();

    $pending = $loan->repayments()->where('status', '!=', 'paid')->orderBy('due_date')->get();

    expect((float) $loan->fresh()->balance)->toBe(2000.0)
        ->and($pending)->toHaveCount(6)
        ->and(round((float) $pending->sum(fn (LoanRepayment $row): float => (float) $row->amount), 2))->toBe(2000.0)
        ->and((float) $pending->first()->amount)->toBe(333.33)
        ->and((float) $pending->last()->amount)->toBe(333.35)
        ->and($pending->pluck('due_date')->map->toDateTimeString()->all())->toBe($dueDates);
});

it('keeps the scheduled interest when re-spreading a loan schedule after a return', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07LoanOrder($product, 2, $member, 10);
    $loan = Loan::sole();
    mkt07Admin();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Wrong size',
        'refund_method' => 'loan',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasNoErrors();

    $return = SaleReturn::sole();
    $this->post(route('admin.commerce.returns.approve', $return))->assertSessionHasNoErrors();

    $pending = $loan->repayments()->where('status', '!=', 'paid')->orderBy('due_date')->get();

    expect((float) $loan->fresh()->balance)->toBe(4400.0)
        ->and($pending)->toHaveCount(6)
        ->and(round((float) $pending->sum(fn (LoanRepayment $row): float => (float) $row->principal_portion), 2))->toBe(2000.0)
        ->and(round((float) $pending->sum(fn (LoanRepayment $row): float => (float) $row->interest_portion), 2))->toBe(2400.0)
        ->and(round((float) $pending->sum(fn (LoanRepayment $row): float => (float) $row->amount), 2))->toBe(4400.0);
});

it('clears the remaining schedule when a loan-funded order is fully returned', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07LoanOrder($product, 2, $member);
    $loan = Loan::sole();
    mkt07Admin();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Not wanted',
        'refund_method' => 'loan',
        'items' => mkt07Lines($order, 2),
    ])->assertSessionHasNoErrors();

    $return = SaleReturn::sole();
    $this->post(route('admin.commerce.returns.approve', $return))->assertSessionHasNoErrors();

    $loan->refresh();

    expect((float) $loan->balance)->toBe(0.0)
        ->and($loan->status)->toBe('completed')
        ->and($loan->repayments()->where('status', '!=', 'paid')->count())->toBe(0)
        ->and($loan->repayments()->count())->toBe(1)
        ->and($order->fresh()->status)->toBe('refunded');
});

it('refuses a cash refund method for a loan-funded order', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07LoanOrder($product, 2, $member);
    mkt07Admin();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Not needed',
        'refund_method' => 'cash',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasErrors('order');

    expect(SaleReturn::count())->toBe(0);
});

it('refunds the remaining units and value after a partial return', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 2, $member);
    $admin = mkt07Admin();
    $batch = ProductBatch::sole();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'One faulty item',
        'refund_method' => 'cash',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasNoErrors();

    $return = SaleReturn::sole();
    $this->post(route('admin.commerce.returns.approve', $return))->assertSessionHasNoErrors();

    expect($batch->fresh()->quantity_current)->toBe(4)
        ->and(app(LedgerService::class)->balance('revenue.sales'))->toBe('2000.00');

    $this->post(route('admin.commerce.orders.refund', $order), [
        'reason' => 'Refund the rest',
    ])->assertSessionHasNoErrors();

    $order->refresh();

    expect($order->status)->toBe('refunded')
        ->and($order->payment_status)->toBe('refunded')
        ->and($order->returns()->count())->toBe(1)
        ->and($batch->fresh()->quantity_current)->toBe(5)
        ->and(app(LedgerService::class)->balance('revenue.sales'))->toBe('0.00')
        ->and(app(LedgerService::class)->balance('cash.bank'))->toBe('0.00');
});

it('refuses to refund while a return is still pending', function () {
    $member = User::factory()->create();
    $product = mkt07Product();
    $order = mkt07FulfilledOrder($product, 2, $member);
    $admin = mkt07Admin();

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'One faulty item',
        'refund_method' => 'cash',
        'items' => mkt07Lines($order, 1),
    ])->assertSessionHasNoErrors();

    $this->post(route('admin.commerce.orders.refund', $order), [
        'reason' => 'Refund the rest',
    ])->assertSessionHasErrors('order');

    expect($order->fresh()->status)->toBe('fulfilled')
        ->and(SaleReturn::sole()->status)->toBe('requested');
});
