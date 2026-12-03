<?php

use App\Accounting\Exceptions\ClosedPeriodException;
use App\Accounting\JournalLine;
use App\Accounting\LedgerService;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Models\Account;
use App\Models\FiscalPeriod;
use App\Models\GoodsReceivedNote;
use App\Models\InventoryTransaction;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierPayable;
use App\Models\User;
use App\Services\GoodsReceiptService;
use App\Services\InventoryService;
use App\Services\PurchaseOrderService;
use App\Services\SupplierPaymentService;
use App\Services\SupplierPaymentVoucherService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class, RbacSeeder::class]);
});

function proc04Admin(array $permissions): User
{
    $admin = User::factory()->admin()->create();
    $role = Role::create([
        'name' => 'proc04_'.Str::lower(Str::random(10)),
        'label' => 'PROC-04 test role',
        'guard' => 'admin',
        'is_system' => false,
    ]);

    foreach ($permissions as $name) {
        $permission = Permission::where('name', $name)->firstOrFail();
        $role->permissions()->syncWithoutDetaching([$permission->id]);
    }

    $admin->roles()->attach($role->id, ['assigned_at' => now()]);
    $admin->load('roles.permissions');
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function proc04SuperAdmin(): User
{
    $admin = User::query()->whereHas('roles', fn ($query) => $query->where('name', 'super_admin'))->firstOrFail();
    $admin->load('roles.permissions');
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function proc04PayGrn(GoodsReceivedNote $grn, Account $account, User $maker, User $approver, User $confirmer, string $amount): PaymentVoucher
{
    $payable = SupplierPayable::where('source_id', $grn->id)->sole();
    $service = app(SupplierPaymentService::class);
    $payment = $service->create([
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $grn->supplier_id,
        'account_id' => $account->id,
        'amount' => $amount,
        'payment_method' => 'bank_transfer',
        'description' => 'Controlled GRN settlement',
        'payment_date' => today()->toDateString(),
        'wht_rate' => '0.0000',
        'allocations' => [['supplier_payable_id' => $payable->id, 'amount' => $amount]],
    ], $maker);
    $service->submit($payment, $maker);

    return $service->confirm($service->approve($payment->fresh(), $approver), [
        'idempotency_key' => (string) Str::uuid(),
        'payment_reference' => 'GRN-PAY-'.strtoupper(Str::random(10)),
    ], $confirmer);
}

function proc04ApprovedOrder(Supplier $supplier, Store $store, Product $product, User $maker, User $approver, int $quantity = 10, string $unitCost = '10.0000', string $taxRate = '7.5000'): PurchaseOrder
{
    $orders = app(PurchaseOrderService::class);
    $order = $orders->create([
        'supplier_id' => $supplier->id,
        'store_id' => $store->id,
        'order_date' => today()->toDateString(),
        'payment_terms_days' => 21,
        'currency' => 'NGN',
        'lines' => [[
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'tax_rate' => $taxRate,
        ]],
    ], $maker);
    $orders->submit($order, $maker);

    return $orders->approve($order, $approver);
}

/**
 * @return array<string, mixed>
 */
function proc04ReceiptData(PurchaseOrder $order, int $accepted, int $rejected = 0, array $overrides = []): array
{
    $item = $order->items()->firstOrFail();

    return [
        'purchase_order_id' => $order->id,
        'supplier_id' => $order->supplier_id,
        'store_id' => $order->store_id,
        'received_date' => today()->toDateString(),
        'notes' => 'Partial delivery',
        'items' => [[
            'purchase_order_item_id' => $item->id,
            'product_id' => $item->product_id,
            'accepted_quantity' => $accepted,
            'rejected_quantity' => $rejected,
            'rejection_reason' => $rejected > 0 ? 'Damaged on arrival' : null,
            'unit_cost' => '1.0000',
            'tax_rate' => '0.0000',
        ]],
        ...$overrides,
    ];
}

function proc04Line(JournalEntry $journal, string $code)
{
    $accountId = Account::where('code', $code)->value('id');

    return $journal->lines->firstWhere('account_id', $accountId);
}

it('records a PO linked partial receipt with exact VAT freight and rejected quantities', function () {
    $maker = proc04Admin(['procurement.orders.manage', 'procurement.orders.approve', 'commerce.grn.manage']);
    $checker = proc04Admin(['commerce.grn.confirm', 'commerce.sales.process']);
    $supplier = Supplier::factory()->create(['payment_terms_days' => 21, 'default_vat_rate' => '7.5000']);
    $store = Store::create(['name' => 'Receiving Store', 'is_active' => true]);
    $product = Product::factory()->create(['price' => 10000, 'is_inventory_tracked' => true]);
    $order = proc04ApprovedOrder($supplier, $store, $product, $maker, $checker, 4, '0.3333', '7.5000');
    $service = app(GoodsReceiptService::class);

    $grn = $service->create(proc04ReceiptData($order, 3, 1, [
        'freight_amount' => '0.0100',
        'additional_nonrecoverable_tax_amount' => '0.0200',
        'total' => '999999.0000',
    ]), $maker);

    expect($grn->status)->toBe('draft')
        ->and($grn->store_id)->toBe($store->id)
        ->and($grn->supplier_snapshot)->not->toHaveKey('bank_details')
        ->and($grn->subtotal)->toBe('1.0000')
        ->and($grn->tax_total)->toBe('0.0800')
        ->and($grn->freight_amount)->toBe('0.0100')
        ->and($grn->nonrecoverable_tax_amount)->toBe('0.0200')
        ->and($grn->landed_cost_total)->toBe('1.0300')
        ->and($grn->total)->toBe('1.1100')
        ->and($grn->totalKobo())->toBe(111)
        ->and($grn->items->sole()->unit_cost)->toBe('0.3333')
        ->and($grn->items->sole()->tax_rate)->toBe('7.5000')
        ->and($grn->items->sole()->accepted_quantity)->toBe(3)
        ->and($grn->items->sole()->rejected_quantity)->toBe(1)
        ->and(ProductBatch::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0);

    $confirmed = $service->confirm($grn, $checker);
    $journal = JournalEntry::where('idempotency_key', 'grn.received:'.$grn->id)->sole();
    $batch = ProductBatch::where('goods_received_note_item_id', $grn->fresh()->items->sole()->id)->sole();
    $payable = SupplierPayable::where('source_id', $grn->id)->sole();

    expect($confirmed->status)->toBe('confirmed')
        ->and($confirmed->confirmed_by_id)->toBe($checker->id)
        ->and($batch->quantity_received)->toBe(3)
        ->and($batch->quantity_current)->toBe(3)
        ->and($batch->store_id)->toBe($store->id)
        ->and($batch->currentValueKobo())->toBe(103)
        ->and($batch->cost_adjustment_kobo)->toBe(1)
        ->and(proc04Line($journal, '1400')->type)->toBe('debit')
        ->and(JournalLine::toKobo((string) proc04Line($journal, '1400')->amount))->toBe(103)
        ->and(JournalLine::toKobo((string) proc04Line($journal, '1150')->amount))->toBe(8)
        ->and(proc04Line($journal, '2000')->type)->toBe('credit')
        ->and(JournalLine::toKobo((string) proc04Line($journal, '2000')->amount))->toBe(111)
        ->and($payable->outstandingKobo())->toBe(111)
        ->and($payable->due_date->toDateString())->toBe(today()->addDays(21)->toDateString())
        ->and(app(PurchaseOrderService::class)->receiptProgress($order)['received_quantity'])->toBe(3);

    $this->post(route('admin.commerce.pos.checkout'), [
        'is_walk_in' => true,
        'customer_name' => 'Walk-in',
        'sale_type' => 'CASH',
        'payment_method' => 'cash',
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $sale = Sale::latest('id')->firstOrFail();
    $saleJournal = JournalEntry::where('idempotency_key', 'sale:'.$sale->id.':cogs')->sole();
    $ledger = app(LedgerService::class);

    expect($batch->fresh()->quantity_current)->toBe(2)
        ->and($batch->fresh()->currentValueKobo())->toBe(69)
        ->and(JournalLine::toKobo((string) proc04Line($saleJournal, '5300')->amount))->toBe(34)
        ->and(JournalLine::toKobo($ledger->balance('inventory')))->toBe(69);
});

it('allocates freight and additional tax without losing residual kobo across lines', function () {
    $maker = proc04Admin(['commerce.grn.manage', 'commerce.grn.non-po']);
    $checker = proc04Admin(['commerce.grn.confirm']);
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Allocation Store', 'is_active' => true]);
    $expensiveProduct = Product::factory()->create(['is_inventory_tracked' => true]);
    $lowerCostProduct = Product::factory()->create(['is_inventory_tracked' => true]);
    $service = app(GoodsReceiptService::class);

    $grn = $service->create([
        'supplier_id' => $supplier->id,
        'store_id' => $store->id,
        'received_date' => today()->toDateString(),
        'freight_amount' => '30.0000',
        'additional_nonrecoverable_tax_amount' => '30.0000',
        'items' => [
            [
                'product_id' => $expensiveProduct->id,
                'accepted_quantity' => 2,
                'unit_cost' => '100.0000',
                'tax_rate' => '0.0000',
            ],
            [
                'product_id' => $lowerCostProduct->id,
                'accepted_quantity' => 1,
                'unit_cost' => '80.0000',
                'tax_rate' => '0.0000',
            ],
        ],
    ], $maker);

    expect($grn->freight_amount)->toBe('30.0000')
        ->and($grn->additional_nonrecoverable_tax_amount)->toBe('30.0000')
        ->and($grn->landed_cost_total)->toBe('340.0000')
        ->and($grn->total)->toBe('340.0000')
        ->and($grn->items->firstWhere('product_id', $expensiveProduct->id)->landed_cost)->toBe('242.8600')
        ->and($grn->items->firstWhere('product_id', $lowerCostProduct->id)->landed_cost)->toBe('97.1400');

    $service->confirm($grn, $checker);

    $journal = JournalEntry::where('idempotency_key', 'grn.received:'.$grn->id)->sole();
    $payable = SupplierPayable::where('source_id', $grn->id)->sole();
    $batches = ProductBatch::query()->get()->keyBy('product_id');

    expect($batches[$expensiveProduct->id]->currentValueKobo())->toBe(24_286)
        ->and($batches[$lowerCostProduct->id]->currentValueKobo())->toBe(9_714)
        ->and($batches->sum(fn (ProductBatch $batch): int => $batch->currentValueKobo()))->toBe(34_000)
        ->and(JournalLine::toKobo((string) proc04Line($journal, '1400')->amount))->toBe(34_000)
        ->and(JournalLine::toKobo((string) proc04Line($journal, '2000')->amount))->toBe(34_000)
        ->and($payable->outstandingKobo())->toBe(34_000);
});

it('keeps nonrecoverable VAT in inventory and out of input VAT for authorized non PO receipts', function () {
    $maker = proc04Admin(['commerce.grn.manage', 'commerce.grn.non-po']);
    $checker = proc04Admin(['commerce.grn.confirm']);
    $supplier = Supplier::factory()->create(['status' => 'active']);
    $store = Store::create(['name' => 'Non-PO Store', 'is_active' => true]);
    $product = Product::factory()->create(['is_inventory_tracked' => true]);
    $service = app(GoodsReceiptService::class);
    $grn = $service->create([
        'supplier_id' => $supplier->id,
        'store_id' => $store->id,
        'received_date' => today()->toDateString(),
        'items' => [[
            'product_id' => $product->id,
            'accepted_quantity' => 2,
            'unit_cost' => '10.0000',
            'tax_rate' => '7.5000',
            'tax_recoverable' => false,
        ]],
    ], $maker);
    $service->confirm($grn, $checker);

    $journal = JournalEntry::where('idempotency_key', 'grn.received:'.$grn->id)->sole();
    $batch = ProductBatch::sole();

    expect($grn->fresh()->total)->toBe('21.5000')
        ->and($grn->fresh()->nonrecoverable_tax_amount)->toBe('1.5000')
        ->and($batch->currentValueKobo())->toBe(2_150)
        ->and(proc04Line($journal, '1150'))->toBeNull()
        ->and(JournalLine::toKobo((string) proc04Line($journal, '1400')->amount))->toBe(2_150)
        ->and(SupplierPayable::sole()->outstandingKobo())->toBe(2_150);
});

it('requires the non PO receiving capability without granting it to storekeepers', function () {
    $manager = proc04Admin(['commerce.grn.manage']);
    $supplier = Supplier::factory()->create(['status' => 'active']);
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create(['is_inventory_tracked' => true]);
    $data = [
        'supplier_id' => $supplier->id,
        'store_id' => $store->id,
        'received_date' => today()->toDateString(),
        'items' => [['product_id' => $product->id, 'accepted_quantity' => 1, 'unit_cost' => '10.0000']],
    ];

    expect(fn () => app(GoodsReceiptService::class)->create($data, $manager))
        ->toThrow(InvalidProcurementStateException::class, 'non-PO receiving permission');
    expect(Role::where('name', 'storekeeper')->firstOrFail()->hasPermission('commerce.grn.non-po'))->toBeFalse()
        ->and(Role::where('name', 'admin')->firstOrFail()->hasPermission('commerce.grn.non-po'))->toBeTrue()
        ->and(GoodsReceivedNote::count())->toBe(0);
});

it('blocks cumulative over receipt while drafts reserve accepted PO quantity', function () {
    $maker = proc04Admin(['procurement.orders.manage', 'procurement.orders.approve', 'commerce.grn.manage']);
    $checker = proc04Admin(['procurement.orders.approve', 'commerce.grn.confirm']);
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create(['is_inventory_tracked' => true]);
    $order = proc04ApprovedOrder($supplier, $store, $product, $maker, $checker, 3);
    $service = app(GoodsReceiptService::class);

    expect(fn () => $service->create(proc04ReceiptData($order, 4), $maker))
        ->toThrow(InvalidProcurementStateException::class, 'cannot exceed');

    $first = $service->create(proc04ReceiptData($order, 2), $maker);
    expect(fn () => $service->create(proc04ReceiptData($order, 2), $maker))
        ->toThrow(InvalidProcurementStateException::class, 'cannot exceed');

    $service->cancel($first, $checker, 'Duplicate draft');
    $second = $service->create(proc04ReceiptData($order, 2), $maker);
    $service->confirm($second, $checker);

    expect(fn () => $service->create(proc04ReceiptData($order, 2), $maker))
        ->toThrow(InvalidProcurementStateException::class, 'cannot exceed');
    expect(GoodsReceivedNote::count())->toBe(2);
});

it('requires a rejection reason and keeps rejected goods out of inventory and payables', function () {
    $maker = proc04Admin(['procurement.orders.manage', 'procurement.orders.approve', 'commerce.grn.manage']);
    $checker = proc04Admin(['procurement.orders.approve', 'commerce.grn.confirm']);
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create(['is_inventory_tracked' => true]);
    $order = proc04ApprovedOrder($supplier, $store, $product, $maker, $checker, 3);
    $service = app(GoodsReceiptService::class);
    $data = proc04ReceiptData($order, 0, 3);
    $data['items'][0]['rejection_reason'] = null;

    expect(fn () => $service->create($data, $maker))->toThrow(InvalidArgumentException::class, 'reason is required');

    $data['items'][0]['rejection_reason'] = 'All units failed quality inspection';
    $grn = $service->create($data, $maker);
    $service->confirm($grn, $checker);

    expect($grn->fresh()->totalKobo())->toBe(0)
        ->and(ProductBatch::count())->toBe(0)
        ->and(InventoryTransaction::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0)
        ->and(SupplierPayable::count())->toBe(0)
        ->and(app(PurchaseOrderService::class)->receiptProgress($order)['received_quantity'])->toBe(0);
});

it('reserves draft receipts against PO cancellation and closure', function () {
    $maker = proc04Admin(['procurement.orders.manage', 'procurement.orders.approve', 'commerce.grn.manage']);
    $approver = proc04Admin(['procurement.orders.approve', 'procurement.orders.cancel', 'commerce.grn.manage']);
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create(['is_inventory_tracked' => true]);
    $order = proc04ApprovedOrder($supplier, $store, $product, $maker, $approver, 3);
    $grn = app(GoodsReceiptService::class)->create(proc04ReceiptData($order, 1), $maker);
    $orders = app(PurchaseOrderService::class);

    expect(fn () => $orders->cancel($order, $approver, 'Stop order'))
        ->toThrow(InvalidProcurementStateException::class, 'Resolve draft goods received notes');
    expect(fn () => $orders->close($order, $approver, 'Close remainder'))
        ->toThrow(InvalidProcurementStateException::class, 'Resolve draft goods received notes');

    app(GoodsReceiptService::class)->cancel($grn, $approver, 'Receiving cancelled');
    $orders->cancel($order, $approver, 'Stop order after draft cancellation');

    expect($order->fresh()->status)->toBe('cancelled');
});

it('enforces maker checker separation for super admins through HTTP', function () {
    $superAdmin = proc04SuperAdmin();
    $supplier = Supplier::factory()->create(['status' => 'active']);
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create(['is_inventory_tracked' => true]);

    $this->post(route('admin.commerce.grn.store'), [
        'supplier_id' => $supplier->id,
        'store_id' => $store->id,
        'received_date' => today()->toDateString(),
        'items' => [['product_id' => $product->id, 'accepted_quantity' => 1, 'unit_cost' => '10.0000']],
    ])->assertRedirect(route('admin.commerce.grn.index'))->assertSessionHasNoErrors();
    $grn = GoodsReceivedNote::sole();

    $this->post(route('admin.commerce.grn.confirm', $grn))
        ->assertSessionHasErrors('error');
    expect($grn->fresh()->status)->toBe('draft')
        ->and($grn->fresh()->received_by_id)->toBe($superAdmin->id)
        ->and(ProductBatch::count())->toBe(0);

    $checker = proc04Admin(['commerce.grn.confirm']);
    $this->post(route('admin.commerce.grn.confirm', $grn))
        ->assertSessionHasNoErrors();
    expect($grn->fresh()->status)->toBe('confirmed')
        ->and($grn->fresh()->confirmed_by_id)->toBe($checker->id);
});

it('replays confirmation without duplicating stock journals or payables', function () {
    $maker = proc04Admin(['procurement.orders.manage', 'procurement.orders.approve', 'commerce.grn.manage']);
    $checker = proc04Admin(['procurement.orders.approve', 'commerce.grn.confirm']);
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create(['is_inventory_tracked' => true]);
    $order = proc04ApprovedOrder($supplier, $store, $product, $maker, $checker, 3);
    $service = app(GoodsReceiptService::class);
    $grn = $service->create(proc04ReceiptData($order, 2), $maker);

    $service->confirm($grn, $checker);
    $replay = $service->confirm($grn, $checker);

    expect($replay->id)->toBe($grn->id)
        ->and(ProductBatch::count())->toBe(1)
        ->and(InventoryTransaction::count())->toBe(1)
        ->and(JournalEntry::count())->toBe(1)
        ->and(SupplierPayable::count())->toBe(1)
        ->and(InventoryTransaction::sole()->idempotency_key)->toBe('grn.received:'.$grn->id.':'.$grn->fresh()->items->sole()->id);
});

it('rolls back the entire confirmation when the receipt period is closed', function () {
    $maker = proc04Admin(['procurement.orders.manage', 'procurement.orders.approve', 'commerce.grn.manage']);
    $checker = proc04Admin(['procurement.orders.approve', 'commerce.grn.confirm']);
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create(['is_inventory_tracked' => true]);
    $order = proc04ApprovedOrder($supplier, $store, $product, $maker, $checker, 3);
    $service = app(GoodsReceiptService::class);
    $grn = $service->create(proc04ReceiptData($order, 2), $maker);
    FiscalPeriod::query()->update(['status' => 'closed']);

    expect(fn () => $service->confirm($grn, $checker))->toThrow(ClosedPeriodException::class);

    expect($grn->fresh()->status)->toBe('draft')
        ->and($grn->fresh()->confirmed_by_id)->toBeNull()
        ->and(ProductBatch::count())->toBe(0)
        ->and(InventoryTransaction::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0)
        ->and(SupplierPayable::count())->toBe(0)
        ->and($order->fresh()->status)->toBe('approved');
});

it('reverses an untouched receipt through mirror accounting payable and stock entries', function () {
    $maker = proc04Admin(['procurement.orders.manage', 'procurement.orders.approve', 'commerce.grn.manage']);
    $checker = proc04Admin(['procurement.orders.approve', 'commerce.grn.confirm']);
    $reverser = proc04Admin(['commerce.grn.reverse']);
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create(['is_inventory_tracked' => true]);
    $order = proc04ApprovedOrder($supplier, $store, $product, $maker, $checker, 3);
    $service = app(GoodsReceiptService::class);
    $grn = $service->create(proc04ReceiptData($order, 2), $maker);
    $service->confirm($grn, $checker);
    $originalJournalId = $grn->fresh()->journal_entry_id;
    $payable = SupplierPayable::where('source_id', $grn->id)->sole();

    $service->reverse($grn, $reverser, 'Delivery returned to supplier');
    $replay = $service->reverse($grn, $reverser, 'Delivery returned to supplier');
    $reversed = $grn->fresh();
    $batch = ProductBatch::sole();
    $reversal = JournalEntry::whereKey($reversed->reversal_journal_entry_id)->sole();

    expect($replay->status)->toBe('reversed')
        ->and($reversed->status)->toBe('reversed')
        ->and($reversed->journal_entry_id)->toBe($originalJournalId)
        ->and($reversed->reversed_by_id)->toBe($reverser->id)
        ->and($batch->quantity_current)->toBe(0)
        ->and($batch->status->value)->toBe('depleted')
        ->and(InventoryTransaction::where('type', 'OUT')->count())->toBe(1)
        ->and(JournalEntry::count())->toBe(2)
        ->and(proc04Line($reversal, '1400')->type)->toBe('credit')
        ->and($payable->fresh()->status)->toBe('cancelled')
        ->and($payable->fresh()->outstandingKobo())->toBe(0)
        ->and($payable->fresh()->recognizedKobo())->toBe(2_150)
        ->and(app(PurchaseOrderService::class)->receiptProgress($order)['received_quantity'])->toBe(0)
        ->and($order->fresh()->status)->toBe('approved');
});

it('blocks reversal after stock issue or supplier payment allocation', function () {
    $maker = proc04Admin(['procurement.orders.manage', 'procurement.orders.approve', 'commerce.grn.manage']);
    $checker = proc04Admin(['procurement.orders.approve', 'commerce.grn.confirm']);
    $reverser = proc04Admin(['commerce.grn.reverse']);
    $paymentMaker = proc04Admin(['accounting.supplier-payments.prepare']);
    $paymentApprover = proc04Admin(['accounting.supplier-payments.approve']);
    $paymentConfirmer = proc04Admin(['accounting.supplier-payments.confirm']);
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create(['is_inventory_tracked' => true]);
    $order = proc04ApprovedOrder($supplier, $store, $product, $maker, $checker, 3);
    $service = app(GoodsReceiptService::class);

    $issuedGrn = $service->confirm($service->create(proc04ReceiptData($order, 1), $maker), $checker);
    app(InventoryService::class)->deductStock($product, 1, 'PROC-04 stock issue', $issuedGrn->id, $store);

    expect($service->reversalBlockers($issuedGrn))->toContain('The received stock has been issued or adjusted.');
    expect(fn () => $service->reverse($issuedGrn, $reverser, 'Unsafe stock reversal'))
        ->toThrow(InvalidProcurementStateException::class, 'issued or adjusted');
    expect($issuedGrn->fresh()->status)->toBe('confirmed')
        ->and(ProductBatch::where('goods_received_note_item_id', $issuedGrn->fresh()->items->sole()->id)->sole()->quantity_current)->toBe(0);

    $paidGrn = $service->confirm($service->create(proc04ReceiptData($order, 1), $maker), $checker);
    $payment = proc04PayGrn(
        $paidGrn,
        Account::where('code', '1000')->firstOrFail(),
        $paymentMaker,
        $paymentApprover,
        $paymentConfirmer,
        '10.00',
    );

    expect($service->reversalBlockers($paidGrn))->toContain('A supplier payment allocation depends on this goods receipt.');
    expect(fn () => $service->reverse($paidGrn, $reverser, 'Unsafe paid reversal'))
        ->toThrow(InvalidProcurementStateException::class, 'payment allocation');
    expect($paidGrn->fresh()->status)->toBe('confirmed')
        ->and(PaymentVoucher::whereKey($payment->id)->where('status', 'paid')->count())->toBe(1)
        ->and(JournalEntry::where('idempotency_key', 'like', 'reversal:%')->count())->toBe(0);
});

it('renders PO aware GRN screens without exposing supplier banking details', function () {
    $admin = proc04Admin([
        'procurement.orders.manage', 'procurement.orders.approve',
        'commerce.grn.view', 'commerce.grn.manage', 'commerce.grn.confirm',
        'commerce.grn.reverse', 'commerce.grn.non-po',
    ]);
    $checker = proc04Admin(['procurement.orders.approve']);
    $supplier = Supplier::factory()->withBankDetails()->create(['payment_terms_days' => 21]);
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create(['is_inventory_tracked' => true]);
    $order = proc04ApprovedOrder($supplier, $store, $product, $admin, $checker, 3);
    $grn = app(GoodsReceiptService::class)->create(proc04ReceiptData($order, 1), $admin);

    $this->actingAs($admin, 'admin')->get(route('admin.commerce.grn.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/commerce/grn/index'));
    $this->actingAs($admin, 'admin')->get(route('admin.commerce.grn.create'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/commerce/grn/create')
        ->has('purchaseOrders', 1)
        ->where('purchaseOrders.0.items.0.remaining_quantity', 3)
        ->where('canReceiveNonPo', true));
    $this->actingAs($admin, 'admin')->get(route('admin.commerce.grn.edit', $grn))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/commerce/grn/edit'));
    $this->actingAs($admin, 'admin')->get(route('admin.commerce.grn.show', $grn))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/commerce/grn/show')
        ->where('canConfirm', false)
        ->where('grn.status', 'draft'));
    $this->actingAs($admin, 'admin')->get(route('admin.commerce.grn.print', $grn))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/commerce/grn/print'));

    $page = $this->get(route('admin.commerce.grn.create'))->viewData('page');
    expect(json_encode($page['props']))->not->toContain($supplier->bank_details['account_number']);
});

it('caps cumulative receipt value at the approved PO line rounding across partial receipts', function () {
    $maker = proc04Admin(['procurement.orders.manage', 'procurement.orders.approve', 'commerce.grn.manage']);
    $checker = proc04Admin(['procurement.orders.approve', 'commerce.grn.confirm']);
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Rounding Store', 'is_active' => true]);
    $product = Product::factory()->create(['is_inventory_tracked' => true]);
    $order = proc04ApprovedOrder($supplier, $store, $product, $maker, $checker, 3, '0.0050', '50.0000');
    $service = app(GoodsReceiptService::class);
    $recognizedSubtotalKobo = 0;
    $recognizedTaxKobo = 0;
    $expected = [
        ['subtotal_kobo' => 1, 'tax_kobo' => 1],
        ['subtotal_kobo' => 0, 'tax_kobo' => 0],
        ['subtotal_kobo' => 1, 'tax_kobo' => 0],
    ];

    foreach ($expected as $amounts) {
        $grn = $service->create(proc04ReceiptData($order, 1), $maker);
        $confirmed = $service->confirm($grn, $checker);
        $item = $confirmed->items->sole();
        $recognizedSubtotalKobo += JournalLine::toKobo((string) $item->line_subtotal);
        $recognizedTaxKobo += JournalLine::toKobo((string) $item->tax_amount);

        expect(JournalLine::toKobo((string) $item->line_subtotal))->toBe($amounts['subtotal_kobo'])
            ->and(JournalLine::toKobo((string) $item->tax_amount))->toBe($amounts['tax_kobo']);
    }

    expect($recognizedSubtotalKobo)->toBe(2)
        ->and($recognizedTaxKobo)->toBe(1)
        ->and($order->items()->sole()->line_subtotal)->toBe('0.0200')
        ->and($order->items()->sole()->line_tax)->toBe('0.0100')
        ->and(app(PurchaseOrderService::class)->receiptProgress($order)['received_quantity'])->toBe(3)
        ->and($order->fresh()->status)->toBe('received');
});

it('settles a linked GRN payable including VAT freight and nonrecoverable tax', function () {
    $maker = proc04Admin(['commerce.grn.manage', 'commerce.grn.non-po']);
    $checker = proc04Admin(['commerce.grn.confirm']);
    $paymentMaker = proc04Admin(['accounting.supplier-payments.prepare']);
    $paymentApprover = proc04Admin(['accounting.supplier-payments.approve']);
    $paymentConfirmer = proc04Admin(['accounting.supplier-payments.confirm']);
    $supplier = Supplier::factory()->create(['status' => 'active']);
    $store = Store::create(['name' => 'Payment Store', 'is_active' => true]);
    $product = Product::factory()->create(['is_inventory_tracked' => true]);
    $grn = app(GoodsReceiptService::class)->create([
        'supplier_id' => $supplier->id,
        'store_id' => $store->id,
        'received_date' => today()->toDateString(),
        'freight_amount' => '10.0000',
        'additional_nonrecoverable_tax_amount' => '5.0000',
        'items' => [[
            'product_id' => $product->id,
            'accepted_quantity' => 2,
            'unit_cost' => '100.0000',
            'tax_rate' => '7.5000',
        ]],
    ], $maker);
    app(GoodsReceiptService::class)->confirm($grn, $checker);
    $payments = app(SupplierPaymentVoucherService::class);

    expect($grn->fresh()->totalKobo())->toBe(23_000)
        ->and($payments->outstandingGrns()->firstWhere('id', $grn->id)['total'])->toBe('230.00')
        ->and($payments->outstandingGrns()->firstWhere('id', $grn->id)['outstanding'])->toBe('230.00');

    $voucher = proc04PayGrn(
        $grn,
        Account::where('code', '1000')->firstOrFail(),
        $paymentMaker,
        $paymentApprover,
        $paymentConfirmer,
        '230.00',
    );

    expect($voucher->status)->toBe('paid')
        ->and(SupplierPayable::where('source_id', $grn->id)->sole()->settledKobo())->toBe(23_000)
        ->and(SupplierPayable::where('source_id', $grn->id)->sole()->outstandingKobo())->toBe(0)
        ->and($payments->outstandingGrns()->firstWhere('id', $grn->id))->toBeNull();
});

it('backfills legacy GRN header totals from their item values', function () {
    $actor = proc04Admin(['commerce.grn.manage']);
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Legacy Store', 'is_active' => true]);
    $product = Product::factory()->create(['is_inventory_tracked' => true]);
    $migration = require database_path('migrations/2026_11_29_202319_backfill_legacy_goods_received_note_totals.php');
    $grnId = (string) Str::ulid();
    $now = now();

    DB::table('goods_received_notes')->insert([
        'id' => $grnId,
        'supplier_id' => $supplier->id,
        'store_id' => $store->id,
        'grn_number' => 'GRN-LEGACY-001',
        'status' => 'confirmed',
        'received_by_id' => $actor->id,
        'received_date' => today()->toDateString(),
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    DB::table('goods_received_note_items')->insert([
        [
            'id' => (string) Str::ulid(),
            'goods_received_note_id' => $grnId,
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_cost' => '10.0050',
            'created_at' => $now,
            'updated_at' => $now,
        ],
        [
            'id' => (string) Str::ulid(),
            'goods_received_note_id' => $grnId,
            'product_id' => $product->id,
            'quantity' => 3,
            'unit_cost' => '1.2345',
            'created_at' => $now,
            'updated_at' => $now,
        ],
    ]);

    $migration->up();
    $grn = GoodsReceivedNote::findOrFail($grnId);

    expect($grn->subtotal)->toBe('23.7135')
        ->and($grn->tax_total)->toBe('0.0000')
        ->and($grn->freight_amount)->toBe('0.0000')
        ->and($grn->nonrecoverable_tax_amount)->toBe('0.0000')
        ->and($grn->additional_nonrecoverable_tax_amount)->toBe('0.0000')
        ->and($grn->landed_cost_total)->toBe('23.7135')
        ->and($grn->total)->toBe('23.7135')
        ->and($grn->items->sum('accepted_quantity'))->toBe(5);
});
