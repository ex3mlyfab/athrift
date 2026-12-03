<?php

use App\Accounting\LedgerService;
use App\Commerce\OrderService;
use App\Enums\BatchStatus;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\Loan;
use App\Models\MemberReceivable;
use App\Models\MemberReceivableAllocation;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\MemberReceivableService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function acc09Admin(): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function acc09StockedProduct(): Product
{
    $product = Product::factory()->create([
        'price' => 2000,
        'is_inventory_tracked' => true,
    ]);

    ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => 10,
        'quantity_current' => 10,
        'unit_cost' => 1500,
        'status' => BatchStatus::Active,
    ]);

    return $product;
}

function acc09Line(JournalEntry $journal, string $code): ?LedgerLine
{
    $accountId = Account::where('code', $code)->value('id');

    return $journal->lines->firstWhere('account_id', $accountId);
}

function acc09Sale(string $saleType, ?User $member, float $total = 4000): Sale
{
    return Sale::create([
        'member_id' => $member?->id,
        'sale_type' => $saleType,
        'total_amount' => $total,
        'status' => 'completed',
        'sale_date' => now(),
    ]);
}

it('posts a cash sale to cash and revenue with matching cogs', function () {
    acc09Admin();
    $product = acc09StockedProduct();

    $this->post(route('admin.commerce.pos.checkout'), [
        'is_walk_in' => true,
        'sale_type' => 'CASH',
        'payment_method' => 'cash',
        'items' => [['product_id' => $product->id, 'quantity' => 2]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $sale = Sale::sole();
    $revenue = JournalEntry::where('idempotency_key', 'sale:'.$sale->id)->firstOrFail();
    $cogs = JournalEntry::where('idempotency_key', 'sale:'.$sale->id.':cogs')->firstOrFail();

    expect(acc09Line($revenue, '1000')->type)->toBe('debit')
        ->and((string) acc09Line($revenue, '1000')->amount)->toBe('4000.0000')
        ->and(acc09Line($revenue, '4300')->type)->toBe('credit')
        ->and(acc09Line($cogs, '5300')->type)->toBe('debit')
        ->and((string) acc09Line($cogs, '5300')->amount)->toBe('3000.0000')
        ->and(acc09Line($cogs, '1400')->type)->toBe('credit');
});

it('posts a loan funded sale against the loan receivable', function () {
    $member = User::factory()->create();
    $sale = acc09Sale('LOAN', $member);

    app(AccountingService::class)->recordSale($sale, 0.0);

    $journal = JournalEntry::where('idempotency_key', 'sale:'.$sale->id)->firstOrFail();

    expect(acc09Line($journal, '1300')->type)->toBe('debit')
        ->and(acc09Line($journal, '1300')->member_id)->toBe($member->id)
        ->and(acc09Line($journal, '4300')->type)->toBe('credit')
        ->and((string) acc09Line($journal, '4300')->amount)->toBe('4000.0000');
});

it('posts a member credit sale against the member receivable', function () {
    acc09Admin();
    $member = User::factory()->create();
    $product = acc09StockedProduct();

    $this->post(route('admin.commerce.pos.checkout'), [
        'is_walk_in' => false,
        'member_id' => $member->id,
        'sale_type' => 'CREDIT',
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $sale = Sale::sole();
    $journal = JournalEntry::where('idempotency_key', 'sale:'.$sale->id)->firstOrFail();

    expect($sale->sale_type)->toBe('CREDIT')
        ->and($sale->member_id)->toBe($member->id)
        ->and(Loan::count())->toBe(0)
        ->and(acc09Line($journal, '1200')->type)->toBe('debit')
        ->and(acc09Line($journal, '1200')->member_id)->toBe($member->id)
        ->and((string) acc09Line($journal, '1200')->amount)->toBe('2000.0000')
        ->and(acc09Line($journal, '4300')->type)->toBe('credit');
});

it('rejects a credit sale for a walk-in customer', function () {
    acc09Admin();
    $product = acc09StockedProduct();

    $this->post(route('admin.commerce.pos.checkout'), [
        'is_walk_in' => true,
        'sale_type' => 'CREDIT',
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ])->assertSessionHasErrors('sale_type');

    expect(Sale::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0);
});

it('posts a cash sale return against revenue and restocks inventory', function () {
    $sale = acc09Sale('CASH', null);
    $service = app(AccountingService::class);

    $service->recordSaleReturn($sale, 2000.0, 1500.0);
    $service->recordSaleReturn($sale, 2000.0, 1500.0);

    $refund = JournalEntry::where('idempotency_key', 'sale.return:'.$sale->id.':full')->firstOrFail();
    $restock = JournalEntry::where('idempotency_key', 'sale.return:'.$sale->id.':full:inventory')->firstOrFail();

    expect(JournalEntry::where('idempotency_key', 'like', 'sale.return:'.$sale->id.'%')->count())->toBe(2)
        ->and(acc09Line($refund, '4300')->type)->toBe('debit')
        ->and(acc09Line($refund, '1000')->type)->toBe('credit')
        ->and((string) acc09Line($refund, '1000')->amount)->toBe('2000.0000')
        ->and(acc09Line($restock, '1400')->type)->toBe('debit')
        ->and(acc09Line($restock, '5300')->type)->toBe('credit')
        ->and((string) acc09Line($restock, '1400')->amount)->toBe('1500.0000');
});

it('applies a credit sale return against the member receivable', function () {
    $member = User::factory()->create();
    $sale = acc09Sale('CREDIT', $member);

    app(MemberReceivableService::class)->chargeCreditSale($sale);
    app(AccountingService::class)->recordSaleReturn($sale, 4000.0, 0.0, 'receivable.members', 'R1');

    $journal = JournalEntry::where('idempotency_key', 'sale.return:'.$sale->id.':R1')->firstOrFail();

    expect(acc09Line($journal, '4300')->type)->toBe('debit')
        ->and(acc09Line($journal, '1200')->type)->toBe('credit')
        ->and(acc09Line($journal, '1200')->member_id)->toBe($member->id)
        ->and(MemberReceivable::sole()->outstandingKobo())->toBe(0)
        ->and(MemberReceivableAllocation::where('type', MemberReceivableAllocation::TYPE_RETURN)->count())->toBe(1);
});

it('refuses to refund a credit sale in cash', function () {
    $sale = acc09Sale('CREDIT', User::factory()->create());

    expect(fn () => app(AccountingService::class)->recordSaleReturn($sale, 1000.0))
        ->toThrow(InvalidArgumentException::class);
});

it('refuses an unsupported return refund purpose', function () {
    $sale = acc09Sale('CASH', null);

    expect(fn () => app(AccountingService::class)->recordSaleReturn($sale, 1000.0, 0.0, 'revenue.sales'))
        ->toThrow(InvalidArgumentException::class);
});

it('posts a credit settlement to cash and clears the member receivable', function () {
    $admin = acc09Admin();
    $member = User::factory()->create();
    $product = acc09StockedProduct();

    $this->post(route('admin.commerce.pos.checkout'), [
        'is_walk_in' => false,
        'member_id' => $member->id,
        'sale_type' => 'CREDIT',
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $sale = Sale::sole();
    $payment = $sale->payments()->sole();

    app(OrderService::class)->confirmPayment($sale, $admin, 'CREDIT-REF-1');

    $journal = JournalEntry::where('idempotency_key', 'credit.settlement:'.$payment->id)->firstOrFail();

    expect(acc09Line($journal, '1000')->type)->toBe('debit')
        ->and((string) acc09Line($journal, '1000')->amount)->toBe('2000.0000')
        ->and(acc09Line($journal, '1200')->type)->toBe('credit')
        ->and(acc09Line($journal, '1200')->member_id)->toBe($member->id)
        ->and(app(LedgerService::class)->memberBalance((string) $member->id, 'receivable.members'))->toBe('0.00');

    app(AccountingService::class)->recordCreditSettlement($payment->fresh());

    expect(JournalEntry::where('idempotency_key', 'like', 'credit.settlement:%')->count())->toBe(1);
});
