<?php

use App\Commerce\OrderService;
use App\Enums\BatchStatus;
use App\Models\ActivityLog;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\User;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function mkt05Admin(): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function mkt05Actor(string $role): User
{
    $user = User::factory()->admin()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());
    app('auth')->guard('admin')->setUser($user);

    return $user;
}

function mkt05Product(int $quantity = 5): Product
{
    $product = Product::factory()->create([
        'price' => 2000,
        'is_inventory_tracked' => true,
    ]);

    ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => $quantity,
        'quantity_current' => $quantity,
        'unit_cost' => 1500,
        'status' => BatchStatus::Active,
    ]);

    return $product;
}

function mkt05TransferOrder(Product $product, int $quantity = 2): Sale
{
    $member = User::factory()->create();

    return app(OrderService::class)->placePortalOrder(
        $member,
        [['product' => $product, 'quantity' => $quantity]],
        ['payment_method' => 'transfer', 'idempotency_key' => (string) Str::uuid()],
    );
}

function mkt05CashOrder(Product $product, int $quantity = 2): Sale
{
    return app(OrderService::class)->placePosOrder(
        null,
        [['product' => $product, 'quantity' => $quantity]],
        'CASH',
        ['payment_method' => 'cash', 'customer_name' => 'Walk-in Buyer'],
    );
}

function mkt05CreditOrder(Product $product, int $quantity = 2): Sale
{
    return app(OrderService::class)->placePosOrder(
        User::factory()->create(),
        [['product' => $product, 'quantity' => $quantity]],
        'CREDIT',
    );
}

it('serves the order list to viewers and blocks users without the permission', function () {
    mkt05Admin();

    $this->get(route('admin.commerce.orders.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/commerce/orders/index'));

    mkt05Actor('auditor');
    $this->get(route('admin.commerce.orders.index'))->assertOk();

    $outsider = User::factory()->admin()->create();
    app('auth')->guard('admin')->setUser($outsider);
    $this->get(route('admin.commerce.orders.index'))->assertForbidden();
});

it('blocks auditors from mutating orders', function () {
    $product = mkt05Product();
    $order = mkt05TransferOrder($product);

    mkt05Actor('auditor');

    $this->post(route('admin.commerce.orders.confirm-payment', $order), ['reference' => 'BANK-1'])
        ->assertForbidden();

    $this->post(route('admin.commerce.orders.cancel', $order), ['reason' => 'Duplicate'])
        ->assertForbidden();

    $this->post(route('admin.commerce.orders.refund', $order), ['reason' => 'Duplicate'])
        ->assertForbidden();

    expect(SalePayment::where('sale_id', $order->id)->value('status'))->toBe('pending');
});

it('confirms a pending transfer payment, allocates stock and posts the sale', function () {
    $product = mkt05Product();
    $order = mkt05TransferOrder($product, 2);
    $admin = mkt05Admin();

    expect($order->status)->toBe('pending_payment')
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe(5)
        ->and(JournalEntry::where('idempotency_key', 'sale:'.$order->id)->exists())->toBeFalse();

    $this->post(route('admin.commerce.orders.confirm-payment', $order), ['reference' => 'TRX-8891'])
        ->assertRedirect(route('admin.commerce.orders.show', $order))
        ->assertSessionHasNoErrors();

    $order->refresh();
    $payment = SalePayment::where('sale_id', $order->id)->sole();

    expect($order->status)->toBe('processing')
        ->and($order->payment_status)->toBe('paid')
        ->and($payment->status)->toBe('confirmed')
        ->and($payment->reference)->toBe('TRX-8891')
        ->and($payment->confirmed_by)->toBe($admin->id)
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe(3)
        ->and(JournalEntry::where('idempotency_key', 'sale:'.$order->id)->exists())->toBeTrue()
        ->and(ActivityLog::where('action', 'order.payment.confirmed')->where('subject_id', $order->id)->where('actor_id', $admin->id)->exists())->toBeTrue();
});

it('records a part payment on a credit sale through the admin route', function () {
    $product = mkt05Product();
    $order = mkt05CreditOrder($product, 2);
    mkt05Admin();

    $this->post(route('admin.commerce.orders.confirm-payment', $order), [
        'reference' => 'PART-1',
        'amount' => '1500',
        'idempotency_key' => 'partial-http-1',
    ])->assertRedirect(route('admin.commerce.orders.show', $order))
        ->assertSessionHasNoErrors();

    $order->refresh();

    expect($order->payment_status)->toBe('partial')
        ->and(SalePayment::where('sale_id', $order->id)->where('status', 'pending')->value('amount'))->toBe('2500.00')
        ->and(SalePayment::where('sale_id', $order->id)->where('status', 'confirmed')->value('amount'))->toBe('1500.00')
        ->and(ActivityLog::where('action', 'order.credit.partial')->where('subject_id', $order->id)->exists())->toBeTrue();

    $this->post(route('admin.commerce.orders.confirm-payment', $order), ['amount' => '0'])
        ->assertSessionHasErrors('amount');

    $this->post(route('admin.commerce.orders.confirm-payment', $order), ['amount' => '2500'])
        ->assertSessionHasNoErrors();

    expect($order->fresh()->payment_status)->toBe('paid')
        ->and(SalePayment::where('sale_id', $order->id)->where('status', 'pending')->exists())->toBeFalse();
});

it('rejects a part payment on a non-credit order', function () {
    $product = mkt05Product();
    $order = mkt05TransferOrder($product);
    mkt05Admin();

    $this->post(route('admin.commerce.orders.confirm-payment', $order), ['amount' => '100'])
        ->assertSessionHasErrors('order');

    expect(SalePayment::where('sale_id', $order->id)->value('status'))->toBe('pending')
        ->and($order->fresh()->status)->toBe('pending_payment');
});

it('cancels an unpaid order without touching stock or the ledger', function () {
    $product = mkt05Product();
    $order = mkt05TransferOrder($product);
    mkt05Admin();

    $this->post(route('admin.commerce.orders.cancel', $order), ['reason' => 'Member changed their mind'])
        ->assertRedirect(route('admin.commerce.orders.show', $order))
        ->assertSessionHasNoErrors();

    $order->refresh();

    expect($order->status)->toBe('cancelled')
        ->and($order->cancelled_at)->not->toBeNull()
        ->and(SalePayment::where('sale_id', $order->id)->value('status'))->toBe('failed')
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe(5)
        ->and(JournalEntry::where('idempotency_key', 'like', 'sale:%'.$order->id.'%')->exists())->toBeFalse()
        ->and(ActivityLog::where('action', 'order.cancelled')->where('subject_id', $order->id)->exists())->toBeTrue();
});

it('requires a reason to cancel an order', function () {
    $product = mkt05Product();
    $order = mkt05TransferOrder($product);
    mkt05Admin();

    $this->post(route('admin.commerce.orders.cancel', $order), [])
        ->assertSessionHasErrors('reason');

    expect($order->fresh()->status)->toBe('pending_payment');
});

it('cancels a settled order with a restock and reversal posting', function () {
    $product = mkt05Product();
    $order = mkt05CashOrder($product, 2);
    mkt05Admin();

    expect($order->status)->toBe('processing');

    $this->post(route('admin.commerce.orders.cancel', $order), ['reason' => 'Customer returned goods'])
        ->assertRedirect(route('admin.commerce.orders.show', $order))
        ->assertSessionHasNoErrors();

    $order->refresh();

    expect($order->status)->toBe('cancelled')
        ->and($order->payment_status)->toBe('refunded')
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe(5)
        ->and(JournalEntry::where('idempotency_key', 'sale.return:'.$order->id.':cancel:'.$order->id)->exists())->toBeTrue();
});

it('refunds a settled order and audit-logs the actor', function () {
    $product = mkt05Product();
    $order = mkt05CashOrder($product, 1);
    $admin = mkt05Admin();

    $this->post(route('admin.commerce.orders.refund', $order), ['reason' => 'Faulty item'])
        ->assertRedirect(route('admin.commerce.orders.show', $order))
        ->assertSessionHasNoErrors();

    $order->refresh();

    expect($order->status)->toBe('refunded')
        ->and($order->payment_status)->toBe('refunded')
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe(5)
        ->and(JournalEntry::where('idempotency_key', 'sale.return:'.$order->id.':refund:'.$order->id)->exists())->toBeTrue()
        ->and(ActivityLog::where('action', 'order.refunded')->where('subject_id', $order->id)->where('actor_id', $admin->id)->where('actor_type', 'admin')->exists())->toBeTrue();
});

it('shows the order detail with its timeline and permissions', function () {
    $product = mkt05Product();
    $order = mkt05CashOrder($product, 1);
    mkt05Admin();

    $this->get(route('admin.commerce.orders.show', $order))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/commerce/orders/show')
            ->where('order.order_no', $order->order_no)
            ->where('order.status', 'processing')
            ->where('can.manage', true)
            ->where('can.approve', true)
            ->has('order.items', 1)
            ->has('order.timeline')
        );
});

it('lists returns for staff with the returns permission', function () {
    mkt05Admin();

    $this->get(route('admin.commerce.returns.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/commerce/returns/index'));

    mkt05Actor('auditor');
    $this->get(route('admin.commerce.returns.index'))->assertForbidden();
});

it('requests, approves and rejects returns through the admin endpoints', function () {
    $product = mkt05Product();
    $order = mkt05CashOrder($product, 2);
    mkt05Admin();

    $this->post(route('admin.commerce.orders.ready', $order))->assertSessionHasNoErrors();
    $this->post(route('admin.commerce.orders.fulfil', $order))->assertSessionHasNoErrors();

    $order->refresh();
    $item = $order->items()->sole();

    $this->get(route('admin.commerce.orders.show', $order))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('can.request_return', true)
            ->where('order.returnable.'.$item->id, 2)
        );

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Wrong item delivered',
        'refund_method' => 'cash',
        'items' => [['sale_item_id' => $item->id, 'quantity' => 1, 'restock' => true]],
    ])->assertSessionHasNoErrors();

    $approved = SaleReturn::where('sale_id', $order->id)->sole();

    expect($approved->status)->toBe('requested')
        ->and((float) $approved->refund_amount)->toBe(2000.0);

    $this->post(route('admin.commerce.returns.approve', $approved), ['refund_method' => 'cash'])
        ->assertRedirect(route('admin.commerce.returns.index'))
        ->assertSessionHasNoErrors();

    $approved->refresh();

    expect($approved->status)->toBe('completed')
        ->and((float) $approved->refund_amount)->toBe(2000.0)
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe(4);

    $this->post(route('admin.commerce.orders.returns.store', $order), [
        'reason' => 'Second unit also faulty',
        'items' => [['sale_item_id' => $item->id, 'quantity' => 1, 'restock' => true]],
    ])->assertSessionHasNoErrors();

    $rejected = SaleReturn::where('sale_id', $order->id)->where('status', 'requested')->sole();

    $this->post(route('admin.commerce.returns.reject', $rejected), ['note' => 'Inspected and found intact'])
        ->assertRedirect(route('admin.commerce.returns.index'))
        ->assertSessionHasNoErrors();

    expect($rejected->fresh()->status)->toBe('rejected')
        ->and($product->fresh()->batches()->sum('quantity_current'))->toBe(4);

    $this->get(route('admin.commerce.returns.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('can.approve', true)
            ->has('returns.data', 2)
            ->has('returns.data.0.items', 1)
            ->where('returns.data.0.items.0.restock', true)
        );
});
