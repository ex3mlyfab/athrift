<?php

use App\Accounting\LedgerService;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Models\Account;
use App\Models\GoodsReceivedNote;
use App\Models\InventoryTransaction;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierCredit;
use App\Models\User;
use App\Services\GoodsReceiptService;
use App\Services\SupplierCreditService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

/**
 * @param  list<string>  $permissions
 */
function proc07ReturnAdmin(array $permissions): User
{
    $admin = User::factory()->admin()->create();
    $role = Role::create([
        'name' => 'proc07_return_'.Str::lower(Str::random(10)),
        'label' => 'PROC-07 return test role',
        'guard' => 'admin',
        'is_system' => false,
    ]);

    foreach ($permissions as $name) {
        $permission = Permission::firstOrCreate(
            ['name' => $name],
            ['module' => 'accounting', 'label' => $name],
        );
        $role->permissions()->syncWithoutDetaching([$permission->id]);
    }

    $admin->roles()->attach($role->id, ['assigned_at' => now()]);
    $admin->load('roles.permissions');

    return $admin;
}

function proc07ReturnActors(): array
{
    return [
        'maker' => proc07ReturnAdmin(['accounting.supplier-credits.manage', 'commerce.grn.manage', 'commerce.grn.non-po', 'commerce.sales.process']),
        'approver' => proc07ReturnAdmin(['accounting.supplier-credits.view', 'accounting.supplier-credits.approve', 'accounting.supplier-credits.apply', 'commerce.grn.confirm']),
        'reverser' => proc07ReturnAdmin(['accounting.supplier-credits.approve']),
    ];
}

function proc07ConfirmedGrn(User $maker, User $approver, ?Supplier $supplier = null, ?Product $product = null, int $quantity = 3): GoodsReceivedNote
{
    $supplier ??= Supplier::factory()->create(['status' => 'active']);
    $product ??= Product::factory()->create(['is_inventory_tracked' => true]);
    $service = app(GoodsReceiptService::class);
    $grn = $service->create([
        'supplier_id' => $supplier->id,
        'store_id' => Store::create(['name' => 'Return Store', 'is_active' => true])->id,
        'received_date' => today()->toDateString(),
        'freight_amount' => '0.0100',
        'items' => [[
            'product_id' => $product->id,
            'accepted_quantity' => $quantity,
            'rejected_quantity' => 0,
            'unit_cost' => '10.0000',
            'tax_rate' => '0.0000',
        ]],
    ], $maker);

    return $service->confirm($grn, $approver);
}

/**
 * @return array<string, mixed>
 */
function proc07ReturnPayload(GoodsReceivedNote $grn, int $quantity = 1): array
{
    return [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $grn->supplier_id,
        'supplier_credit_number' => 'RET-'.Str::random(12),
        'type' => 'return',
        'source_id' => $grn->id,
        'credit_date' => today()->toDateString(),
        'reason' => 'Damaged goods returned to supplier',
        'items' => [[
            'goods_received_note_item_id' => $grn->items()->sole()->id,
            'quantity' => $quantity,
        ]],
    ];
}

function proc07ReturnCredit(User $maker, GoodsReceivedNote $grn, int $quantity = 1): SupplierCredit
{
    return app(SupplierCreditService::class)->create(proc07ReturnPayload($grn, $quantity), $maker);
}

function proc07ReturnLine(JournalEntry $journal, string $code): ?LedgerLine
{
    $accountId = Account::where('code', $code)->sole()->id;

    return $journal->lines->firstWhere('account_id', $accountId);
}

it('moves returned stock only on approval and ties inventory to the original batch', function () {
    $actors = proc07ReturnActors();
    $grn = proc07ConfirmedGrn($actors['maker'], $actors['approver']);
    $batch = ProductBatch::where('goods_received_note_item_id', $grn->items()->sole()->id)->sole();
    $service = app(SupplierCreditService::class);
    $credit = proc07ReturnCredit($actors['maker'], $grn);

    expect($credit->status)->toBe('draft')
        ->and($credit->amountKobo())->toBe(1_000)
        ->and($batch->fresh()->quantity_current)->toBe(3)
        ->and($batch->fresh()->currentValueKobo())->toBe(3_001)
        ->and(InventoryTransaction::where('reference_type', SupplierCredit::class)->count())->toBe(0)
        ->and(JournalEntry::where('idempotency_key', 'supplier.credit.approved:'.$credit->id)->count())->toBe(0);

    $service->submit($credit, $actors['maker']);
    $approved = $service->approve($credit->fresh(), [], $actors['approver']);
    $journal = JournalEntry::where('idempotency_key', 'supplier.credit.approved:'.$credit->id)->sole();
    $ledger = app(LedgerService::class);

    expect($approved->status)->toBe('approved')
        ->and($batch->fresh()->quantity_current)->toBe(2)
        ->and($batch->fresh()->currentValueKobo())->toBe(2_001)
        ->and($approved->items()->sole()->inventoryKobo())->toBe(1_000)
        ->and(proc07ReturnLine($journal, '1500')->type)->toBe('debit')
        ->and(proc07ReturnLine($journal, '1400')->type)->toBe('credit')
        ->and(proc07ReturnLine($journal, '1400')->amount)->toBe('10.0000')
        ->and(proc07ReturnLine($journal, '5700'))->toBeNull()
        ->and($ledger->balance('inventory'))->toBe('20.01')
        ->and($service->reconcileSupplier($grn->supplier_id)['difference_kobo'])->toBe(0);
});

it('uses exact remaining batch value and records a return cost true-up', function () {
    $actors = proc07ReturnActors();
    $product = Product::factory()->create(['is_inventory_tracked' => true]);
    $grn = proc07ConfirmedGrn($actors['maker'], $actors['approver'], product: $product);
    $batch = ProductBatch::where('goods_received_note_item_id', $grn->items()->sole()->id)->sole();

    $this->actingAs($actors['maker'], 'admin')
        ->post(route('admin.commerce.pos.checkout'), [
            'is_walk_in' => true,
            'customer_name' => 'Walk-in customer',
            'sale_type' => 'CASH',
            'payment_method' => 'cash',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($batch->fresh()->quantity_current)->toBe(2)
        ->and($batch->fresh()->currentValueKobo())->toBe(2_001);

    $service = app(SupplierCreditService::class);
    $credit = proc07ReturnCredit($actors['maker'], $grn);
    $service->submit($credit, $actors['maker']);
    $approved = $service->approve($credit->fresh(), [], $actors['approver']);
    $journal = JournalEntry::where('idempotency_key', 'supplier.credit.approved:'.$credit->id)->sole();

    expect($approved->amountKobo())->toBe(1_000)
        ->and($approved->items()->sole()->inventoryKobo())->toBe(1_001)
        ->and($approved->items()->sole()->varianceKobo())->toBe(-1)
        ->and($batch->fresh()->quantity_current)->toBe(1)
        ->and($batch->fresh()->currentValueKobo())->toBe(1_000)
        ->and(proc07ReturnLine($journal, '1400')->amount)->toBe('10.0100')
        ->and(proc07ReturnLine($journal, '5700')->type)->toBe('debit')
        ->and(proc07ReturnLine($journal, '5700')->amount)->toBe('0.0100')
        ->and(app(LedgerService::class)->balance('inventory'))->toBe('10.00');
});

it('rejects excess cumulative returns, insufficient stock, and non-original batches', function () {
    $actors = proc07ReturnActors();
    $grn = proc07ConfirmedGrn($actors['maker'], $actors['approver']);
    $service = app(SupplierCreditService::class);
    $first = proc07ReturnCredit($actors['maker'], $grn, 2);
    $second = proc07ReturnCredit($actors['maker'], $grn, 2);
    $service->submit($first, $actors['maker']);
    $service->approve($first->fresh(), [], $actors['approver']);
    $service->submit($second, $actors['maker']);

    expect(fn () => $service->approve($second->fresh(), ['override_reason' => 'Finance exception'], $actors['approver']))
        ->toThrow(InvalidProcurementStateException::class, 'Cumulative credited quantity');

    $service->cancel($second->fresh(), $actors['maker'], 'Return no longer required');

    expect(fn () => proc07ReturnCredit($actors['maker'], $grn, 2))
        ->toThrow(InvalidProcurementStateException::class, 'still on hand');

    $otherGrn = proc07ConfirmedGrn($actors['maker'], $actors['approver'], supplier: $grn->supplier, product: $grn->items()->sole()->product);
    $foreignBatch = ProductBatch::where('goods_received_note_item_id', $otherGrn->items()->sole()->id)->sole();
    $tampered = proc07ReturnCredit($actors['maker'], $grn);
    $tampered->items()->sole()->update(['product_batch_id' => $foreignBatch->id]);
    $service->submit($tampered, $actors['maker']);

    expect(fn () => $service->approve($tampered->fresh(), [], $actors['approver']))
        ->toThrow(InvalidProcurementStateException::class, 'original goods receipt batch');
});

it('reverses an unused return with exact stock and ledger restoration', function () {
    $actors = proc07ReturnActors();
    $grn = proc07ConfirmedGrn($actors['maker'], $actors['approver']);
    $batch = ProductBatch::where('goods_received_note_item_id', $grn->items()->sole()->id)->sole();
    $service = app(SupplierCreditService::class);
    $credit = proc07ReturnCredit($actors['maker'], $grn);
    $service->submit($credit, $actors['maker']);
    $service->approve($credit->fresh(), [], $actors['approver']);
    $original = JournalEntry::where('idempotency_key', 'supplier.credit.approved:'.$credit->id)->sole();

    $reversed = $service->reverse($credit->fresh(), ['reason' => 'Return cancelled by agreement'], $actors['reverser']);
    $reversal = JournalEntry::where('idempotency_key', 'reversal:'.$original->id)->sole();

    expect($reversed->status)->toBe('reversed')
        ->and($reversed->availableKobo())->toBe(0)
        ->and($batch->fresh()->quantity_current)->toBe(3)
        ->and($batch->fresh()->currentValueKobo())->toBe(3_001)
        ->and(InventoryTransaction::where('reference_type', SupplierCredit::class)->where('type', 'OUT')->count())->toBe(1)
        ->and(InventoryTransaction::where('reference_type', SupplierCredit::class)->where('type', 'IN')->count())->toBe(1)
        ->and(proc07ReturnLine($reversal, '1500')->type)->toBe('credit')
        ->and(proc07ReturnLine($reversal, '1400')->type)->toBe('debit')
        ->and(app(LedgerService::class)->balance('inventory'))->toBe('30.01')
        ->and($service->reconcileSupplier($grn->supplier_id)['difference_kobo'])->toBe(0);
});

it('rejects return credits from unconfirmed receipts and reversal after application', function () {
    $actors = proc07ReturnActors();
    $service = app(GoodsReceiptService::class);
    $draft = $service->create([
        'supplier_id' => Supplier::factory()->create(['status' => 'active'])->id,
        'store_id' => Store::create(['name' => 'Draft Store', 'is_active' => true])->id,
        'received_date' => today()->toDateString(),
        'items' => [[
            'product_id' => Product::factory()->create(['is_inventory_tracked' => true])->id,
            'accepted_quantity' => 2,
            'rejected_quantity' => 0,
            'unit_cost' => '10.0000',
            'tax_rate' => '0.0000',
        ]],
    ], $actors['maker']);

    expect(fn () => proc07ReturnCredit($actors['maker'], $draft))
        ->toThrow(InvalidProcurementStateException::class, 'confirmed goods receipts');

    $grn = proc07ConfirmedGrn($actors['maker'], $actors['approver']);
    $credits = app(SupplierCreditService::class);
    $credit = proc07ReturnCredit($actors['maker'], $grn);
    $credits->submit($credit, $actors['maker']);
    $credits->approve($credit->fresh(), [], $actors['approver']);
    $credits->apply($credit->fresh(), [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_payable_id' => $grn->supplierPayable()->sole()->id,
        'amount' => '10.0000',
    ], $actors['approver']);

    expect(fn () => $credits->reverse($credit->fresh(), ['reason' => 'Too late'], $actors['reverser']))
        ->toThrow(InvalidProcurementStateException::class, 'fully unused');
});

it('offers confirmed goods receipt lines on the guarded create page', function () {
    $actors = proc07ReturnActors();
    $manager = proc07ReturnAdmin(['accounting.supplier-credits.manage']);
    proc07ConfirmedGrn($actors['maker'], $actors['approver']);

    $this->actingAs($manager, 'admin')
        ->get(route('admin.accounting.supplier-credits.create'))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('admin/accounting/supplier-credits/create')
            ->has('grns.0.items.0.id'));
});
