<?php

use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Models\ActivityLog;
use App\Models\GoodsReceivedNote;
use App\Models\GoodsReceivedNoteItem;
use App\Models\InventoryTransaction;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierPayable;
use App\Models\User;
use App\Services\PurchaseOrderService;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RbacSeeder::class);
});

function po03Admin(array $permissions = ['procurement.orders.view', 'procurement.orders.manage', 'procurement.orders.approve', 'procurement.orders.cancel']): User
{
    $admin = User::factory()->admin()->create();
    $role = Role::create([
        'name' => 'po03_'.Str::lower(Str::random(10)),
        'label' => 'PO-03 test role',
        'guard' => 'admin',
        'is_system' => false,
    ]);

    foreach ($permissions as $name) {
        $permission = Permission::firstOrCreate(
            ['name' => $name],
            ['module' => Str::before($name, '.'), 'label' => $name],
        );
        $role->permissions()->syncWithoutDetaching([$permission->id]);
    }

    $admin->roles()->attach($role->id, ['assigned_at' => now()]);
    $admin->load('roles.permissions');
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function po03SuperAdmin(): User
{
    $admin = User::query()->whereHas('roles', fn ($query) => $query->where('name', 'super_admin'))->firstOrFail();
    $admin->load('roles.permissions');

    return $admin;
}

function po03Payload(Supplier $supplier, Store $store, Product $product, array $overrides = []): array
{
    return [
        'supplier_id' => $supplier->id,
        'store_id' => $store->id,
        'order_date' => today()->toDateString(),
        'expected_date' => today()->addDays(14)->toDateString(),
        'currency' => 'NGN',
        'notes' => 'Quarterly procurement',
        'lines' => [[
            'product_id' => $product->id,
            'description' => 'Snapshot description',
            'uom' => 'Piece',
            'quantity' => 3,
            'unit_cost' => '33.3333',
            'tax_rate' => '7.5000',
        ]],
        ...$overrides,
    ];
}

function po03ApprovedOrder(Supplier $supplier, Store $store, Product $product, User $maker, User $approver, array $overrides = []): PurchaseOrder
{
    $service = app(PurchaseOrderService::class);
    $order = $service->create(po03Payload($supplier, $store, $product, $overrides), $maker);
    $service->submit($order, $maker);

    return $service->approve($order, $approver);
}

function po03Grn(PurchaseOrder $order, int $quantity, string $status = 'confirmed'): GoodsReceivedNote
{
    $item = $order->items()->firstOrFail();
    $grn = GoodsReceivedNote::create([
        'supplier_id' => $order->supplier_id,
        'store_id' => $order->store_id,
        'purchase_order_id' => $order->id,
        'status' => $status,
        'received_by_id' => $order->created_by,
        'received_date' => today(),
    ]);
    GoodsReceivedNoteItem::create([
        'goods_received_note_id' => $grn->id,
        'purchase_order_item_id' => $item->id,
        'product_id' => $item->product_id,
        'quantity' => $quantity,
        'accepted_quantity' => $quantity,
        'rejected_quantity' => 0,
        'ordered_quantity' => $item->quantity,
        'unit_cost' => $item->unit_cost,
    ]);

    return $grn;
}

it('calculates exact kobo totals on the server and snapshots commercial terms', function () {
    $maker = po03Admin();
    $supplier = Supplier::factory()->create([
        'payment_terms_days' => 45,
        'default_vat_rate' => '7.5000',
        'bank_details' => ['bank_name' => 'Private Bank', 'account_number' => '9988776655'],
    ]);
    $store = Store::create(['name' => 'Main Store', 'location' => 'Ikeja', 'is_active' => true]);
    $product = Product::factory()->create(['name' => 'Original product', 'description' => 'Original description']);
    $payload = po03Payload($supplier, $store, $product, [
        'total' => '1.0000',
        'subtotal' => '2.0000',
        'tax_total' => '3.0000',
        'lines' => [[
            'product_id' => $product->id,
            'description' => 'Snapshot description',
            'quantity' => 3,
            'unit_cost' => '33.3333',
            'tax_rate' => '7.5000',
            'line_total' => '999999.0000',
        ]],
    ]);

    $order = app(PurchaseOrderService::class)->create($payload, $maker);

    expect($order->subtotal)->toBe('100.0000')
        ->and($order->tax_total)->toBe('7.5000')
        ->and($order->total)->toBe('107.5000')
        ->and($order->totalKobo())->toBe(10750)
        ->and($order->items->sole()->line_subtotal)->toBe('100.0000')
        ->and($order->items->sole()->line_tax)->toBe('7.5000')
        ->and($order->items->sole()->line_total)->toBe('107.5000')
        ->and($order->payment_terms_days)->toBe(45)
        ->and($order->supplier_snapshot['payment_terms_days'])->toBe(45)
        ->and($order->supplier_snapshot['default_vat_rate'])->toBe('7.5000')
        ->and($order->supplier_snapshot)->not->toHaveKey('bank_details')
        ->and($order->store_snapshot['name'])->toBe('Main Store')
        ->and($order->items->sole()->product_snapshot['name'])->toBe('Original product')
        ->and($order->items->sole()->description)->toBe('Snapshot description');
});

it('allows draft edits but rejects direct changes after approval', function () {
    $maker = po03Admin();
    $approver = po03Admin();
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create();
    $service = app(PurchaseOrderService::class);
    $order = $service->create(po03Payload($supplier, $store, $product), $maker);
    $payload = po03Payload($supplier, $store, $product, [
        'lines' => [[
            'id' => $order->items->sole()->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'unit_cost' => '40.0000',
            'tax_rate' => '0.0000',
        ]],
    ]);

    $service->update($order, $payload, $maker);
    expect($order->fresh()->total)->toBe('200.0000');

    $service->submit($order, $maker);
    $service->approve($order, $approver);

    expect(fn () => $service->update($order, $payload, $maker))
        ->toThrow(InvalidProcurementStateException::class, 'Only an unsubmitted draft');
    expect($order->fresh()->total)->toBe('200.0000');
});

it('ignores client totals through the validated HTTP boundary', function () {
    $maker = po03Admin(['procurement.orders.manage']);
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create();

    $this->post(route('admin.procurement.orders.store'), po03Payload($supplier, $store, $product, [
        'total' => '0.0000',
        'subtotal' => '0.0000',
        'tax_total' => '0.0000',
        'lines' => [[
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_cost' => '1250.5555',
            'tax_rate' => '0.0000',
            'line_total' => '1.0000',
        ]],
    ]))->assertRedirect();

    $order = PurchaseOrder::firstOrFail();
    expect($order->subtotal)->toBe('2501.1100')
        ->and($order->total)->toBe('2501.1100')
        ->and($order->created_by)->toBe($maker->id);
});

it('enforces maker checker separation even for a super admin', function () {
    $superAdmin = po03SuperAdmin();
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create();
    $service = app(PurchaseOrderService::class);
    $order = $service->create(po03Payload($supplier, $store, $product), $superAdmin);
    $service->submit($order, $superAdmin);

    expect(fn () => $service->approve($order, $superAdmin))
        ->toThrow(InvalidProcurementStateException::class, 'different administrator');
    expect(fn () => $service->reject($order, $superAdmin, 'Self rejection'))
        ->toThrow(InvalidProcurementStateException::class, 'different administrator');

    $approver = po03Admin();
    $service->approve($order, $approver);
    expect($order->fresh()->status)->toBe('approved');
});

it('keeps approved values unchanged until a separately approved revision is applied', function () {
    $maker = po03Admin();
    $approver = po03Admin();
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create();
    $service = app(PurchaseOrderService::class);
    $order = po03ApprovedOrder($supplier, $store, $product, $maker, $approver);
    $originalTotal = $order->total;
    $payload = po03Payload($supplier, $store, $product, [
        'reason' => 'Supplier increased the quantity',
        'lines' => [[
            'id' => $order->items->sole()->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'unit_cost' => '33.3333',
            'tax_rate' => '7.5000',
        ]],
    ]);

    $revision = $service->revise($order, $payload, $maker);
    expect($order->fresh()->total)->toBe($originalTotal)
        ->and($order->fresh()->status)->toBe('approved')
        ->and($order->fresh()->pending_revision_id)->toBe($revision->id)
        ->and($revision->after_snapshot['total'])->toBe('358.3300');

    expect(fn () => $service->approveRevision($order, $maker))
        ->toThrow(InvalidProcurementStateException::class, 'different administrator');

    $service->approveRevision($order, $approver);
    expect($order->fresh()->total)->toBe('358.3300')
        ->and($order->fresh()->revision_number)->toBe(1)
        ->and($order->fresh()->pending_revision_id)->toBeNull()
        ->and($revision->fresh()->status)->toBe('approved');

    expect(fn () => $revision->update(['after_snapshot' => ['total' => '1.0000']]))
        ->toThrow(InvalidProcurementStateException::class, 'immutable');
});

it('supports rejection followed by an audited revision and reapproval', function () {
    $maker = po03Admin();
    $approver = po03Admin();
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create();
    $service = app(PurchaseOrderService::class);
    $order = $service->create(po03Payload($supplier, $store, $product), $maker);
    $service->submit($order, $maker);
    $service->reject($order, $approver, 'Clarify the unit cost');

    expect($order->fresh()->status)->toBe('rejected');
    $payload = po03Payload($supplier, $store, $product, [
        'reason' => 'Corrected the quoted cost',
        'lines' => [[
            'id' => $order->items->sole()->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'unit_cost' => '40.0000',
            'tax_rate' => '7.5000',
        ]],
    ]);
    $service->revise($order, $payload, $maker);
    $service->approveRevision($order, $approver);

    expect($order->fresh()->status)->toBe('approved')
        ->and($order->fresh()->total)->toBe('129.0000')
        ->and($order->fresh()->rejection_reason)->toBeNull();
});

it('includes payables and other approved commitments in credit limit checks', function () {
    $maker = po03Admin();
    $approver = po03Admin();
    $supplier = Supplier::factory()->create(['credit_limit' => '100000.0000']);
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create();
    $service = app(PurchaseOrderService::class);
    $other = po03ApprovedOrder($supplier, $store, $product, $maker, $approver, [
        'lines' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_cost' => '40000.0000',
            'tax_rate' => '0.0000',
        ]],
    ]);
    SupplierPayable::create([
        'supplier_id' => $supplier->id,
        'document_type' => 'invoice',
        'document_number' => 'AP-PO-03',
        'document_date' => today(),
        'due_date' => today()->addDays(30),
        'original_amount' => '30000.0000',
        'recognized_amount' => '30000.0000',
        'settled_amount' => '0.0000',
        'outstanding_amount' => '30000.0000',
        'status' => 'open',
    ]);

    $order = $service->create(po03Payload($supplier, $store, $product, [
        'lines' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_cost' => '40000.0000',
            'tax_rate' => '0.0000',
        ]],
    ]), $maker);
    $service->submit($order, $maker);

    expect(fn () => $service->approve($order, $approver))
        ->toThrow(InvalidProcurementStateException::class, 'credit limit');

    $withinLimit = $service->create(po03Payload($supplier, $store, $product, [
        'lines' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_cost' => '30000.0000',
            'tax_rate' => '0.0000',
        ]],
    ]), $maker);
    $service->submit($withinLimit, $maker);
    $service->approve($withinLimit, $approver);

    $exposure = $service->creditExposure($supplier, $withinLimit->totalKobo(), $withinLimit);
    expect($exposure['payables_kobo'])->toBe(3_000_000)
        ->and($exposure['commitments_kobo'])->toBe(4_000_000)
        ->and($exposure['exposure_kobo'])->toBe(10_000_000)
        ->and($other->fresh()->status)->toBe('approved');
});

it('derives receipt progress only from confirmed purchase order linked grns', function () {
    $maker = po03Admin();
    $approver = po03Admin();
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create();
    $service = app(PurchaseOrderService::class);
    $order = po03ApprovedOrder($supplier, $store, $product, $maker, $approver, [
        'lines' => [[
            'product_id' => $product->id,
            'quantity' => 10,
            'unit_cost' => '10.0000',
            'tax_rate' => '0.0000',
        ]],
    ]);

    po03Grn($order, 4, 'received');
    $service->syncReceiptProgress($order);
    expect($order->fresh()->status)->toBe('approved')
        ->and($service->receiptProgress($order)['received_quantity'])->toBe(0);

    po03Grn($order, 4);
    $service->syncReceiptProgress($order);
    expect($order->fresh()->status)->toBe('partially_received')
        ->and($service->receiptProgress($order)['percentage'])->toBe(40);

    po03Grn($order, 6);
    $service->syncReceiptProgress($order);
    expect($order->fresh()->status)->toBe('received')
        ->and($service->receiptProgress($order)['remaining_quantity'])->toBe(0);
});

it('cancels only before confirmed receipt and closes a partially received remainder', function () {
    $maker = po03Admin();
    $approver = po03Admin();
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create();
    $service = app(PurchaseOrderService::class);
    $cancellable = $service->create(po03Payload($supplier, $store, $product), $maker);
    $service->cancel($cancellable, $approver, 'Supplier discontinued the item');
    expect($cancellable->fresh()->status)->toBe('cancelled');

    $order = po03ApprovedOrder($supplier, $store, $product, $maker, $approver, [
        'lines' => [[
            'product_id' => $product->id,
            'quantity' => 10,
            'unit_cost' => '10.0000',
            'tax_rate' => '0.0000',
        ]],
    ]);
    po03Grn($order, 4);
    $service->syncReceiptProgress($order);

    expect(fn () => $service->cancel($order, $approver, 'Stop the remainder'))
        ->toThrow(InvalidProcurementStateException::class, 'Close the remaining quantity');
    $service->close($order, $approver, 'Remaining six units will not be delivered');
    expect($order->fresh()->status)->toBe('closed')
        ->and($order->fresh()->closure_reason)->toContain('six units');
});

it('prevents revision from removing or reducing a line already linked to a grn', function () {
    $maker = po03Admin();
    $approver = po03Admin();
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create();
    $service = app(PurchaseOrderService::class);
    $order = po03ApprovedOrder($supplier, $store, $product, $maker, $approver, [
        'lines' => [[
            'product_id' => $product->id,
            'quantity' => 10,
            'unit_cost' => '10.0000',
            'tax_rate' => '0.0000',
        ]],
    ]);
    po03Grn($order, 4, 'received');
    $payload = po03Payload($supplier, $store, $product, [
        'reason' => 'Invalid reduction',
        'lines' => [[
            'id' => $order->items->sole()->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'unit_cost' => '10.0000',
            'tax_rate' => '0.0000',
        ]],
    ]);

    expect(fn () => $service->revise($order, $payload, $maker))
        ->toThrow(InvalidProcurementStateException::class, 'linked quantity');
});

it('never creates stock payable or ledger movements from purchase order actions', function () {
    $maker = po03Admin();
    $approver = po03Admin();
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create();
    $service = app(PurchaseOrderService::class);
    $order = po03ApprovedOrder($supplier, $store, $product, $maker, $approver);
    $revisionPayload = po03Payload($supplier, $store, $product, [
        'reason' => 'Refresh price',
        'lines' => [[
            'id' => $order->items->sole()->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'unit_cost' => '33.3333',
            'tax_rate' => '7.5000',
        ]],
    ]);
    $service->revise($order, $revisionPayload, $maker);
    $service->approveRevision($order, $approver);

    expect(JournalEntry::count())->toBe(0)
        ->and(InventoryTransaction::count())->toBe(0)
        ->and(ProductBatch::count())->toBe(0)
        ->and(SupplierPayable::count())->toBe(0)
        ->and(Invoice::count())->toBe(0)
        ->and(PaymentVoucher::count())->toBe(0)
        ->and(ActivityLog::where('subject_type', PurchaseOrder::class)->count())->toBeGreaterThanOrEqual(5);
});

it('renders edit and revision forms without losing existing inactive products', function () {
    $maker = po03Admin();
    $approver = po03Admin();
    $supplier = Supplier::factory()->create(['default_vat_rate' => '7.5000']);
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create();
    $service = app(PurchaseOrderService::class);
    $order = $service->create(po03Payload($supplier, $store, $product), $maker);
    $product->update(['is_active' => false]);

    $this->actingAs($maker, 'admin')->get(route('admin.procurement.orders.edit', $order))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/procurement/orders/edit')
            ->where('defaultVatRate', '7.5000')
            ->has('products', 1)
            ->where('products.0.id', $product->id));

    $service->submit($order, $maker);
    $service->approve($order, $approver);

    $this->actingAs($maker, 'admin')->get(route('admin.procurement.orders.revisions.create', $order))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/procurement/orders/revision')
            ->where('defaultVatRate', '7.5000')
            ->has('products', 1)
            ->where('products.0.id', $product->id)
            ->where('progress.received_quantity', 0));
});

it('gates purchase order routes by exact capabilities and renders admin screens', function () {
    $supplier = Supplier::factory()->create();
    $store = Store::create(['name' => 'Store', 'is_active' => true]);
    $product = Product::factory()->create();
    $maker = po03Admin(['procurement.orders.manage']);
    $order = app(PurchaseOrderService::class)->create(po03Payload($supplier, $store, $product), $maker);

    $this->get(route('admin.procurement.orders.index'))->assertForbidden();
    $this->get(route('admin.procurement.orders.create'))->assertOk();
    $this->post(route('admin.procurement.orders.submit', $order))->assertRedirect();

    $viewer = po03Admin(['procurement.orders.view']);
    $this->get(route('admin.procurement.orders.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/procurement/orders/index'));
    $this->get(route('admin.procurement.orders.show', $order))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/procurement/orders/show')->has('progress'));
    $this->get(route('admin.procurement.orders.print', $order))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/procurement/orders/print'));
    $this->get(route('admin.procurement.orders.create'))->assertForbidden();
    $this->post(route('admin.procurement.orders.approve', $order))->assertForbidden();

    $member = User::factory()->create();
    app('auth')->guard('admin')->logout();
    $this->actingAs($member, 'web')->get(route('admin.procurement.orders.index'))
        ->assertRedirect(route('admin.login'));
});
