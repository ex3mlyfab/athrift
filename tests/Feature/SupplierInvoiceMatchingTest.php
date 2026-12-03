<?php

use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\GoodsReceivedNote;
use App\Models\Invoice;
use App\Models\InvoiceGrnAllocation;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\PaymentVoucher;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierPayable;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\GoodsReceiptService;
use App\Services\PurchaseOrderService;
use App\Services\SupplierInvoiceService;
use App\Services\SupplierPayableService;
use Athrift\Shared\Domain\Money;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

/**
 * @param  list<string>  $permissions
 */
function proc05AdminWithPermissions(array $permissions = ['accounting.bills.view', 'accounting.bills.manage', 'accounting.bills.approve']): User
{
    $admin = User::factory()->admin()->create();
    $role = Role::create([
        'name' => 'proc05_'.Str::lower(Str::random(10)),
        'label' => 'PROC-05 test role',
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

function proc05Admin(): User
{
    return proc05AdminWithPermissions();
}

function proc05SuperAdmin(): User
{
    $admin = proc05AdminWithPermissions();
    $role = Role::firstOrCreate(
        ['name' => 'super_admin'],
        ['label' => 'Super Admin', 'is_system' => true, 'guard' => 'admin'],
    );
    $admin->roles()->attach($role->id, ['assigned_at' => now()]);
    $admin->load('roles.permissions');

    return $admin;
}

/**
 * @return array{supplier: Supplier, product: Product, grn: GoodsReceivedNote, payable: SupplierPayable}
 */
function proc05StockFixture(User $maker, User $confirmer, int $quantity = 3, string $unitCost = '100.0000', string $taxRate = '7.5000'): array
{
    $supplier = Supplier::factory()->create(['payment_terms_days' => 14]);
    $store = Store::create(['name' => 'Invoice matching store', 'is_active' => true]);
    $product = Product::factory()->create(['type' => 'goods', 'is_inventory_tracked' => true]);
    $orders = app(PurchaseOrderService::class);
    $order = $orders->create([
        'supplier_id' => $supplier->id,
        'store_id' => $store->id,
        'order_date' => today()->toDateString(),
        'payment_terms_days' => 14,
        'lines' => [[
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'tax_rate' => $taxRate,
        ]],
    ], $maker);
    $orders->submit($order, $maker);
    $order = $orders->approve($order, $confirmer);
    $receipts = app(GoodsReceiptService::class);
    $grn = $receipts->create([
        'supplier_id' => $supplier->id,
        'store_id' => $store->id,
        'purchase_order_id' => $order->id,
        'received_date' => today()->toDateString(),
        'payment_terms_days' => 14,
        'freight_amount' => '3.0000',
        'items' => [[
            'purchase_order_item_id' => $order->items()->sole()->id,
            'product_id' => $product->id,
            'accepted_quantity' => $quantity,
            'unit_cost' => $unitCost,
            'tax_rate' => $taxRate,
            'tax_recoverable' => true,
        ]],
    ], $maker);
    $grn = $receipts->confirm($grn, $confirmer);

    return [
        'supplier' => $supplier,
        'product' => $product,
        'grn' => $grn,
        'payable' => SupplierPayable::where('source_id', $grn->id)->sole(),
    ];
}

/**
 * @param  array{supplier: Supplier, product: Product, grn: GoodsReceivedNote}  $fixture
 * @return array<string, mixed>
 */
function proc05StockPayload(array $fixture, int $quantity, string $unitCost = '100.0000', string $taxRate = '7.5000', string $freight = '3.0000'): array
{
    $grnItem = $fixture['grn']->items()->sole();

    return [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $fixture['supplier']->id,
        'supplier_invoice_number' => 'SUP-INV-'.Str::random(8),
        'bill_type' => 'stock',
        'issue_date' => today()->toDateString(),
        'payment_terms_days' => 14,
        'items' => [[
            'product_id' => $fixture['product']->id,
            'description' => $fixture['product']->name,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'tax_rate' => $taxRate,
            'tax_recoverable' => true,
            'additional_nonrecoverable_tax' => '0.0000',
            'freight' => $freight,
            'allocations' => [[
                'goods_received_note_item_id' => $grnItem->id,
                'allocated_quantity' => $quantity,
            ]],
        ]],
    ];
}

/**
 * @return array<string, mixed>
 */
function proc05DirectPayload(Supplier $supplier, string $number = 'DIRECT-001'): array
{
    return [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'supplier_invoice_number' => $number,
        'bill_type' => 'direct',
        'issue_date' => today()->toDateString(),
        'payment_terms_days' => 21,
        'purpose' => 'expense.software',
        'notes' => 'Annual licence',
        'items' => [[
            'description' => 'Software licence',
            'quantity' => 1,
            'unit_cost' => '100.0000',
            'tax_rate' => '7.5000',
            'tax_recoverable' => true,
            'additional_nonrecoverable_tax' => '0.0000',
            'freight' => '0.0000',
        ]],
    ];
}

function proc05Pay(SupplierPayable $payable, User $actor, int $amountKobo): PaymentVoucher
{
    auth('admin')->setUser($actor);
    $voucher = PaymentVoucher::create([
        'voucher_number' => 'PV-'.Str::random(10),
        'supplier_id' => $payable->supplier_id,
        'account_id' => Account::where('code', '1000')->sole()->id,
        'amount' => Money::ofKobo($amountKobo)->toDecimal(),
        'currency' => 'NGN',
        'description' => 'Settle supplier invoice',
        'status' => 'paid',
        'prepared_by' => $actor->id,
        'paid_at' => now(),
    ]);
    app(AccountingService::class)->recordPaymentVoucher($voucher);
    app(SupplierPayableService::class)->allocatePayment($voucher);

    return $voucher;
}

function proc05Line(JournalEntry $journal, string $code): ?LedgerLine
{
    $accountId = Account::where('code', $code)->value('id');

    return $journal->lines->firstWhere('account_id', $accountId);
}

it('keeps direct bills as drafts until approval and posts expense plus recoverable VAT', function () {
    $maker = proc05Admin();
    $approver = proc05Admin();
    $poster = proc05Admin();
    $supplier = Supplier::factory()->create(['payment_terms_days' => 30]);
    $service = app(SupplierInvoiceService::class);
    $payload = proc05DirectPayload($supplier);

    $draft = $service->create($payload, $maker);
    $replay = $service->create($payload, $maker);

    expect($draft->status)->toBe('draft')
        ->and($draft->due_date->toDateString())->toBe(today()->addDays(21)->toDateString())
        ->and($draft->totalKobo())->toBe(10_750)
        ->and($draft->supplier_snapshot)->not->toHaveKey('bank_details')
        ->and($replay->id)->toBe($draft->id)
        ->and(Invoice::count())->toBe(1)
        ->and(JournalEntry::count())->toBe(0)
        ->and(SupplierPayable::count())->toBe(0);

    $service->submit($draft, $maker);

    expect(fn () => $service->approve($draft->fresh(), $maker))->toThrow(InvalidProcurementStateException::class, 'different administrator');

    $approved = $service->approve($draft->fresh(), $approver);
    $posted = $service->post($approved, $poster);
    $journal = JournalEntry::where('idempotency_key', 'supplier.bill.posted:'.$draft->id)->sole();
    $payable = SupplierPayable::where('source_id', $draft->id)->sole();

    expect($posted->status)->toBe('posted')
        ->and($posted->journal_entry_id)->toBe($journal->id)
        ->and(proc05Line($journal, '5500')->type)->toBe('debit')
        ->and(JournalLine::toKobo((string) proc05Line($journal, '5500')->amount))->toBe(10_000)
        ->and(JournalLine::toKobo((string) proc05Line($journal, '1150')->amount))->toBe(750)
        ->and(JournalLine::toKobo((string) proc05Line($journal, '2000')->amount))->toBe(10_750)
        ->and($payable->document_number)->toBe('DIRECT-001')
        ->and($payable->outstandingKobo())->toBe(10_750)
        ->and($draft->payableAllocations()->sole()->allocatedKobo())->toBe(10_750);
});

it('enforces supplier scoped case insensitive invoice number uniqueness', function () {
    $maker = proc05Admin();
    $supplier = Supplier::factory()->create();
    $service = app(SupplierInvoiceService::class);
    $service->create(proc05DirectPayload($supplier, 'Invoice-100'), $maker);

    expect(fn () => $service->create(proc05DirectPayload($supplier, ' invoice-100 '), $maker))
        ->toThrow(QueryException::class);

    $other = Supplier::factory()->create();
    expect($service->create(proc05DirectPayload($other, 'INVOICE-100'), $maker)->supplier_id)->toBe($other->id);
});

it('posts an exact stock match without duplicating inventory or AP and synchronises payment status', function () {
    $maker = proc05Admin();
    $confirmer = proc05Admin();
    $approver = proc05Admin();
    $fixture = proc05StockFixture($maker, $confirmer);
    $service = app(SupplierInvoiceService::class);
    $invoice = $service->create(proc05StockPayload($fixture, 3), $maker);
    $batchValue = ProductBatch::sole()->currentValueKobo();
    $service->submit($invoice, $maker);
    $service->approve($invoice->fresh(), $approver);
    $posted = $service->post($invoice->fresh(), $approver);

    expect($posted->status)->toBe('posted')
        ->and($posted->matchedGrnKobo())->toBe(32_550)
        ->and($posted->varianceKobo())->toBe(0)
        ->and($posted->journal_entry_id)->toBeNull()
        ->and(JournalEntry::where('idempotency_key', 'like', 'supplier.invoice.variance:%')->count())->toBe(0)
        ->and(JournalEntry::where('idempotency_key', 'like', 'supplier.bill.posted:%')->count())->toBe(0)
        ->and(SupplierPayable::count())->toBe(1)
        ->and(ProductBatch::sole()->currentValueKobo())->toBe($batchValue)
        ->and($fixture['payable']->fresh()->recognizedKobo())->toBe(32_550)
        ->and($invoice->payableAllocations()->sole()->allocatedKobo())->toBe(32_550);

    proc05Pay($fixture['payable']->fresh(), $approver, 16_275);

    expect($invoice->fresh()->status)->toBe('partially_paid');

    proc05Pay($fixture['payable']->fresh(), $approver, 16_275);

    expect($invoice->fresh()->status)->toBe('paid')
        ->and($fixture['payable']->fresh()->status)->toBe('settled');
});

it('requires an authorised variance override and posts only the stock invoice difference', function () {
    $maker = proc05Admin();
    $confirmer = proc05Admin();
    $approver = proc05Admin();
    $fixture = proc05StockFixture($maker, $confirmer);
    $service = app(SupplierInvoiceService::class);
    $invoice = $service->create(proc05StockPayload($fixture, 3, '110.0000', '7.5000', '4.0000'), $maker);
    $batchValue = ProductBatch::sole()->currentValueKobo();
    $service->submit($invoice, $maker);

    expect($invoice->fresh()->variance_status)->toBe('variance')
        ->and($invoice->fresh()->varianceKobo())->toBe(3_325)
        ->and($invoice->items()->sole()->match_status)->toBe('variance');

    expect(fn () => $service->approve($invoice->fresh(), $approver))->toThrow(InvalidProcurementStateException::class, 'override and reason');

    $service->approve($invoice->fresh(), $approver, ['variance_override_reason' => 'Supplier price increase approved']);
    $posted = $service->post($invoice->fresh(), $approver);
    $journal = JournalEntry::where('idempotency_key', 'supplier.invoice.variance:'.$invoice->id)->sole();

    expect($posted->variance_status)->toBe('overridden')
        ->and($posted->variance_override_by)->toBe($approver->id)
        ->and($journal->lines)->toHaveCount(3)
        ->and(proc05Line($journal, '1400'))->toBeNull()
        ->and(JournalLine::toKobo((string) proc05Line($journal, '5700')->amount))->toBe(3_100)
        ->and(JournalLine::toKobo((string) proc05Line($journal, '1150')->amount))->toBe(225)
        ->and(JournalLine::toKobo((string) proc05Line($journal, '2000')->amount))->toBe(3_325)
        ->and(ProductBatch::sole()->currentValueKobo())->toBe($batchValue)
        ->and($fixture['payable']->fresh()->recognizedKobo())->toBe(35_875)
        ->and(app(SupplierPayableService::class)->reconcileSupplier($fixture['supplier']->id)['difference_kobo'])->toBe(0);
});

it('apportions partial stock invoices cumulatively and blocks overbilling accepted quantities', function () {
    $maker = proc05Admin();
    $confirmer = proc05Admin();
    $approver = proc05Admin();
    $fixture = proc05StockFixture($maker, $confirmer);
    $service = app(SupplierInvoiceService::class);
    $first = $service->create(proc05StockPayload($fixture, 2, '100.0000', '7.5000', '2.0000'), $maker);
    $service->submit($first, $maker);
    $service->approve($first->fresh(), $approver);
    $service->post($first->fresh(), $approver);
    $second = $service->create(proc05StockPayload($fixture, 1, '100.0000', '7.5000', '1.0000'), $maker);
    $service->submit($second, $maker);
    $service->approve($second->fresh(), $approver);
    $service->post($second->fresh(), $approver);

    expect($first->fresh()->matchedGrnKobo())->toBe(21_700)
        ->and($second->fresh()->matchedGrnKobo())->toBe(10_850)
        ->and($first->fresh()->matchedGrnKobo() + $second->fresh()->matchedGrnKobo())->toBe($fixture['payable']->originalKobo())
        ->and(InvoiceGrnAllocation::sum('allocated_quantity'))->toBe(3)
        ->and($fixture['payable']->fresh()->recognizedKobo())->toBe(32_550);

    $third = $service->create(proc05StockPayload($fixture, 1), $maker);

    expect(fn () => $service->submit($third, $maker))->toThrow(InvalidProcurementStateException::class, 'Cumulative billed quantity');
});

it('prevents a GRN confirmer from approving a matched invoice including super admins', function () {
    $maker = proc05Admin();
    $confirmer = proc05Admin();
    $fixture = proc05StockFixture($maker, $confirmer);
    $service = app(SupplierInvoiceService::class);
    $invoice = $service->create(proc05StockPayload($fixture, 3), $maker);
    $service->submit($invoice, $maker);

    expect(fn () => $service->approve($invoice->fresh(), $confirmer))->toThrow(InvalidProcurementStateException::class, 'goods receipt confirmer');
    expect($invoice->fresh()->status)->toBe('pending_match');
});

it('blocks GRN reversal while a submitted invoice allocation depends on it', function () {
    $maker = proc05Admin();
    $confirmer = proc05Admin();
    $reverser = proc05Admin();
    $fixture = proc05StockFixture($maker, $confirmer);
    $service = app(SupplierInvoiceService::class);
    $invoice = $service->create(proc05StockPayload($fixture, 3), $maker);

    expect(app(GoodsReceiptService::class)->reversalBlockers($fixture['grn']))
        ->not->toContain('A supplier invoice allocation depends on this goods receipt.');

    $service->submit($invoice, $maker);

    expect(app(GoodsReceiptService::class)->reversalBlockers($fixture['grn']))
        ->toContain('A supplier invoice allocation depends on this goods receipt.');
    expect(fn () => app(GoodsReceiptService::class)->reverse($fixture['grn'], $reverser, 'Return delivery'))
        ->toThrow(InvalidProcurementStateException::class, 'supplier invoice allocation');

    $service->cancel($invoice->fresh(), $reverser, 'Duplicate invoice');
    expect(app(GoodsReceiptService::class)->reversalBlockers($fixture['grn']))
        ->not->toContain('A supplier invoice allocation depends on this goods receipt.');
});

it('records a negative invoice variance as a supplier credit balance after the GRN was paid', function () {
    $maker = proc05Admin();
    $confirmer = proc05Admin();
    $approver = proc05Admin();
    $fixture = proc05StockFixture($maker, $confirmer);
    proc05Pay($fixture['payable'], $confirmer, $fixture['payable']->outstandingKobo());
    $service = app(SupplierInvoiceService::class);
    $invoice = $service->create(proc05StockPayload($fixture, 3, '90.0000', '7.5000', '0.0000'), $maker);
    $service->submit($invoice, $maker);
    $service->approve($invoice->fresh(), $approver, ['variance_override_reason' => 'Negotiated supplier discount']);
    $posted = $service->post($invoice->fresh(), $approver);
    $payable = $fixture['payable']->fresh();

    expect($posted->status)->toBe('paid')
        ->and($posted->varianceKobo())->toBe(-3_525)
        ->and($payable->recognizedKobo())->toBe(29_025)
        ->and($payable->settledKobo())->toBe(32_550)
        ->and($payable->outstandingKobo())->toBe(-3_525)
        ->and(app(SupplierPayableService::class)->reconcileSupplier($fixture['supplier']->id)['difference_kobo'])->toBe(0);
});

it('audits permitted due date changes before posting', function () {
    $maker = proc05Admin();
    $supplier = Supplier::factory()->create();
    $service = app(SupplierInvoiceService::class);
    $invoice = $service->create(proc05DirectPayload($supplier), $maker);
    $dueDate = today()->addDays(45)->toDateString();
    $service->changeDueDate($invoice, $dueDate, $maker, 'Supplier agreed extended terms');

    expect($invoice->fresh()->due_date->toDateString())->toBe($dueDate)
        ->and(ActivityLog::where('action', 'supplier_invoice.due_date_changed')->sole()->old_values['due_date'])
        ->toBe(today()->addDays(21)->toDateString());
});

it('runs the direct bill workflow over guarded HTTP routes without posting early', function () {
    $maker = proc05Admin();
    $approver = proc05Admin();
    $poster = proc05Admin();
    $supplier = Supplier::factory()->create();

    $this->actingAs($maker, 'admin')
        ->post(route('admin.accounting.bills.store'), proc05DirectPayload($supplier))
        ->assertRedirect(route('admin.accounting.bills.show', Invoice::sole()));
    $bill = Invoice::sole();

    expect($bill->status)->toBe('draft')
        ->and(JournalEntry::count())->toBe(0)
        ->and(SupplierPayable::count())->toBe(0);

    $this->get(route('admin.accounting.bills.show', $bill))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/accounting/bills/show')
            ->where('bill.status', 'draft')
            ->has('bill.items', 1));

    $this->post(route('admin.accounting.bills.submit', $bill))->assertRedirect(route('admin.accounting.bills.show', $bill));
    $this->post(route('admin.accounting.bills.approve', $bill))
        ->assertSessionHasErrors('error');
    expect($bill->fresh()->status)->toBe('pending_match');

    $this->actingAs($approver, 'admin')
        ->post(route('admin.accounting.bills.approve', $bill))
        ->assertRedirect(route('admin.accounting.bills.show', $bill));
    $this->actingAs($poster, 'admin')
        ->post(route('admin.accounting.bills.post', $bill))
        ->assertRedirect(route('admin.accounting.bills.show', $bill));

    expect($bill->fresh()->status)->toBe('posted')
        ->and(JournalEntry::where('idempotency_key', 'supplier.bill.posted:'.$bill->id)->count())->toBe(1)
        ->and(SupplierPayable::where('source_id', $bill->id)->count())->toBe(1);
});

it('updates a draft bill and recalculates exact line and header totals', function () {
    $maker = proc05Admin();
    $supplier = Supplier::factory()->create();
    $payload = proc05DirectPayload($supplier, 'DRAFT-UPDATE-001');
    $this->actingAs($maker, 'admin')
        ->post(route('admin.accounting.bills.store'), $payload)
        ->assertSessionHasNoErrors();
    $bill = Invoice::sole();
    $payload['reference'] = 'BILL-UPDATED-001';
    $payload['payment_terms_days'] = 35;
    $payload['items'][0]['quantity'] = 3;
    $payload['items'][0]['unit_cost'] = '1250.5000';
    $payload['items'][0]['additional_nonrecoverable_tax'] = '100.0000';
    $payload['items'][0]['freight'] = '25.0000';

    $this->put(route('admin.accounting.bills.update', $bill), $payload)
        ->assertRedirect(route('admin.accounting.bills.show', $bill))
        ->assertSessionHasNoErrors();

    $bill->refresh();
    $item = $bill->items()->sole();

    expect($bill->reference)->toBe('BILL-UPDATED-001')
        ->and($bill->due_date->toDateString())->toBe(today()->addDays(35)->toDateString())
        ->and($item->subtotalKobo())->toBe(375_150)
        ->and($item->taxKobo())->toBe(28_136)
        ->and($item->nonrecoverableTaxKobo())->toBe(10_000)
        ->and($item->freightKobo())->toBe(2_500)
        ->and($bill->totalKobo())->toBe(415_786)
        ->and($bill->status)->toBe('draft')
        ->and(JournalEntry::count())->toBe(0)
        ->and(SupplierPayable::count())->toBe(0)
        ->and(ActivityLog::where('action', 'supplier_invoice.updated')->count())->toBe(1);
});

it('returns remaining GRN quantities and reserves them only for active invoice matching', function () {
    $maker = proc05Admin();
    $confirmer = proc05Admin();
    $fixture = proc05StockFixture($maker, $confirmer);
    $grnItem = $fixture['grn']->items()->sole();
    $url = route('admin.accounting.bills.grn-lines', [
        'supplier_id' => $fixture['supplier']->id,
    ]);

    $this->actingAs($maker, 'admin')
        ->getJson($url)
        ->assertSuccessful()
        ->assertJsonPath('lines.0.id', $grnItem->id)
        ->assertJsonPath('lines.0.remaining_quantity', 3)
        ->assertJsonPath('lines.0.allocated_quantity', 0);

    $this->post(route('admin.accounting.bills.store'), proc05StockPayload($fixture, 2))
        ->assertSessionHasNoErrors();
    $bill = Invoice::sole();

    $this->getJson($url)
        ->assertSuccessful()
        ->assertJsonPath('lines.0.remaining_quantity', 3);

    $this->post(route('admin.accounting.bills.submit', $bill))
        ->assertSessionHasNoErrors();

    $this->getJson($url)
        ->assertSuccessful()
        ->assertJsonPath('lines.0.remaining_quantity', 1)
        ->assertJsonPath('lines.0.allocated_quantity', 2);
    $this->get(route('admin.accounting.bills.show', $bill))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('bill.items.0.allocations.0.confirmed_by_id', $confirmer->id)
            ->where('bill.items.0.allocations.0.grn_number', $fixture['grn']->grn_number));
});

it('keeps fully allocated GRN lines visible when a draft selection becomes stale', function () {
    $maker = proc05Admin();
    $confirmer = proc05Admin();
    $fixture = proc05StockFixture($maker, $confirmer);
    $service = app(SupplierInvoiceService::class);
    $draft = $service->create(proc05StockPayload($fixture, 2), $maker);
    $active = $service->create(proc05StockPayload($fixture, 3), $maker);
    $service->submit($active, $maker);
    $url = route('admin.accounting.bills.grn-lines', [
        'supplier_id' => $fixture['supplier']->id,
    ]);

    $this->actingAs($maker, 'admin')
        ->getJson($url)
        ->assertSuccessful()
        ->assertJsonPath('lines.0.id', $fixture['grn']->items()->sole()->id)
        ->assertJsonPath('lines.0.remaining_quantity', 0)
        ->assertJsonPath('lines.0.allocated_quantity', 3);

    expect(fn () => $service->submit($draft->fresh(), $maker))
        ->toThrow(InvalidProcurementStateException::class, 'Cumulative billed quantity');
});

it('converts a stock draft to a mapped direct expense bill', function () {
    $maker = proc05Admin();
    $confirmer = proc05Admin();
    $fixture = proc05StockFixture($maker, $confirmer);
    $bill = app(SupplierInvoiceService::class)->create(proc05StockPayload($fixture, 2), $maker);
    $journalCount = JournalEntry::count();

    $this->actingAs($maker, 'admin')
        ->put(
            route('admin.accounting.bills.update', $bill),
            proc05DirectPayload($fixture['supplier'], 'DIRECT-CONVERT-001'),
        )
        ->assertRedirect(route('admin.accounting.bills.show', $bill))
        ->assertSessionHasNoErrors();

    expect($bill->fresh()->bill_type)->toBe('direct')
        ->and($bill->fresh()->purpose)->toBe('expense.software')
        ->and($bill->fresh()->items()->sole()->grnAllocations()->count())->toBe(0)
        ->and(JournalEntry::count())->toBe($journalCount);
});

it('returns a paginated filtered bill register and its management capability', function () {
    $manager = proc05Admin();
    $supplier = Supplier::factory()->create(['name' => 'Filtered Supplier']);
    $otherSupplier = Supplier::factory()->create(['name' => 'Other Supplier']);
    app(SupplierInvoiceService::class)->create(proc05DirectPayload($supplier, 'FILTER-001'), $manager);
    app(SupplierInvoiceService::class)->create(proc05DirectPayload($otherSupplier, 'FILTER-002'), $manager);

    $this->actingAs($manager, 'admin')
        ->get(route('admin.accounting.bills.index', [
            'supplier_id' => $supplier->id,
            'status' => 'draft',
            'bill_type' => 'direct',
            'period' => 'all',
            'search' => 'FILTER-001',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/accounting/bills/index')
            ->where('canManage', true)
            ->where('filters.supplier_id', $supplier->id)
            ->where('filters.status', 'draft')
            ->has('bills.data', 1)
            ->where('bills.data.0.supplier_invoice_number', 'FILTER-001')
            ->where('bills.total', 1));
});

it('validates duplicate supplier numbers and attachment type over HTTP', function () {
    $manager = proc05AdminWithPermissions(['accounting.bills.manage']);
    $supplier = Supplier::factory()->create();
    $payload = proc05DirectPayload($supplier, 'Invoice-100');
    $this->actingAs($manager, 'admin')
        ->post(route('admin.accounting.bills.store'), $payload)
        ->assertSessionHasNoErrors();
    $bill = Invoice::sole();

    $this->post(route('admin.accounting.bills.store'), [
        ...$payload,
        'idempotency_key' => (string) Str::uuid(),
        'supplier_invoice_number' => '  invoice-100  ',
    ])->assertSessionHasErrors('supplier_invoice_number');

    Storage::fake('local');
    $this->post(route('admin.accounting.bills.attachments.store', $bill), [
        'file' => UploadedFile::fake()->create('invoice.php', 10, 'application/x-httpd-php'),
    ])->assertSessionHasErrors('file');
    expect($bill->attachments()->count())->toBe(0);

    $this->post(route('admin.accounting.bills.attachments.store', $bill), [
        'file' => UploadedFile::fake()->create('supplier-invoice.pdf', 20, 'application/pdf'),
    ])->assertSessionHasNoErrors();
    $attachment = $bill->attachments()->sole();
    $viewer = proc05AdminWithPermissions(['accounting.bills.view']);

    $this->actingAs($viewer, 'admin')
        ->get(route('admin.accounting.bills.attachments.download', [$bill, $attachment]))
        ->assertOk()
        ->assertDownload('supplier-invoice.pdf');
    $this->actingAs($manager, 'admin')
        ->get(route('admin.accounting.bills.attachments.download', [$bill, $attachment]))
        ->assertForbidden();

    $otherBill = Invoice::factory()->create();
    $this->actingAs($viewer, 'admin')
        ->get(route('admin.accounting.bills.attachments.download', [$otherBill, $attachment]))
        ->assertNotFound();
});

it('keeps manage view and approve capabilities separate on bill routes', function () {
    $manager = proc05AdminWithPermissions(['accounting.bills.manage']);
    $viewer = proc05AdminWithPermissions(['accounting.bills.view']);
    $approver = proc05AdminWithPermissions(['accounting.bills.approve']);
    $supplier = Supplier::factory()->create();

    $this->actingAs($manager, 'admin')
        ->post(route('admin.accounting.bills.store'), proc05DirectPayload($supplier))
        ->assertSessionHasNoErrors();
    $bill = Invoice::sole();

    $this->get(route('admin.accounting.bills.show', $bill))->assertForbidden();
    $this->actingAs($viewer, 'admin')
        ->get(route('admin.accounting.bills.show', $bill))
        ->assertOk();
    $this->post(route('admin.accounting.bills.submit', $bill))->assertForbidden();
    $this->actingAs($manager, 'admin')
        ->post(route('admin.accounting.bills.submit', $bill))
        ->assertSessionHasNoErrors();
    $this->actingAs($approver, 'admin')
        ->get(route('admin.accounting.bills.create'))
        ->assertForbidden();
    $this->post(route('admin.accounting.bills.approve', $bill))->assertSessionHasNoErrors();
    $this->actingAs($manager, 'admin')
        ->post(route('admin.accounting.bills.post', $bill))
        ->assertSessionHasNoErrors();

    expect($bill->fresh()->status)->toBe('posted');
});

it('enforces maker checker for super admins over HTTP', function () {
    $superAdmin = proc05SuperAdmin();
    $supplier = Supplier::factory()->create();
    $this->actingAs($superAdmin, 'admin')
        ->post(route('admin.accounting.bills.store'), proc05DirectPayload($supplier))
        ->assertSessionHasNoErrors();
    $bill = Invoice::sole();
    $this->post(route('admin.accounting.bills.submit', $bill))->assertSessionHasNoErrors();
    $this->post(route('admin.accounting.bills.approve', $bill))
        ->assertSessionHasErrors('error');

    expect($bill->fresh()->status)->toBe('pending_match');
});

it('prevents a GRN confirmer from approving its stock invoice over HTTP', function () {
    $maker = proc05Admin();
    $confirmer = proc05Admin();
    $fixture = proc05StockFixture($maker, $confirmer);
    $this->actingAs($maker, 'admin')
        ->post(route('admin.accounting.bills.store'), proc05StockPayload($fixture, 3))
        ->assertSessionHasNoErrors()
        ->assertRedirect();
    $this->assertDatabaseCount('invoices', 1);
    $bill = Invoice::sole();
    $this->post(route('admin.accounting.bills.submit', $bill))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('invoices', 1);
    $this->actingAs($confirmer, 'admin')
        ->post(route('admin.accounting.bills.approve', $bill))
        ->assertSessionHasErrors('error');

    expect($bill->fresh()->status)->toBe('pending_match');
});

it('audits due date dispute resubmission and cancellation over HTTP', function () {
    $maker = proc05Admin();
    $supplier = Supplier::factory()->create();
    $this->actingAs($maker, 'admin')
        ->post(route('admin.accounting.bills.store'), proc05DirectPayload($supplier))
        ->assertSessionHasNoErrors();
    $bill = Invoice::sole();
    $dueDate = today()->addDays(45)->toDateString();

    $this->patch(route('admin.accounting.bills.due-date', $bill), [
        'due_date' => $dueDate,
        'reason' => 'Supplier agreed extended terms',
    ])->assertSessionHasNoErrors();
    $this->post(route('admin.accounting.bills.submit', $bill))->assertSessionHasNoErrors();
    $this->post(route('admin.accounting.bills.dispute', $bill), [
        'reason' => 'Quantity requires supplier confirmation',
    ])->assertSessionHasNoErrors();
    expect($bill->fresh()->status)->toBe('disputed');

    $this->post(route('admin.accounting.bills.submit', $bill))->assertSessionHasNoErrors();
    $this->post(route('admin.accounting.bills.cancel', $bill), [
        'reason' => 'Duplicate supplier document',
    ])->assertSessionHasNoErrors();

    expect($bill->fresh()->status)->toBe('cancelled')
        ->and($bill->fresh()->due_date->toDateString())->toBe($dueDate)
        ->and(ActivityLog::where('action', 'supplier_invoice.due_date_changed')->count())->toBe(1)
        ->and(ActivityLog::where('action', 'supplier_invoice.disputed')->count())->toBe(1)
        ->and(ActivityLog::where('action', 'supplier_invoice.cancelled')->count())->toBe(1)
        ->and(JournalEntry::count())->toBe(0);
});
