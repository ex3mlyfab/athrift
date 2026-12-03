<?php

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Models\Account;
use App\Models\FiscalPeriod;
use App\Models\GoodsReceivedNote;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierPayable;
use App\Models\User;
use App\Services\PurchaseOrderCalculator;
use App\Services\SupplierInvoiceService;
use App\Services\SupplierPayableService;
use App\Services\SupplierPaymentService;
use App\Services\SupplierPaymentVoucherService;
use Athrift\Shared\Domain\Money;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class, RbacSeeder::class]);
});

function proc01AdminWithPermissions(array $permissions): User
{
    $admin = User::factory()->admin()->create();
    $role = Role::create([
        'name' => 'proc01_'.Str::lower(Str::random(10)),
        'label' => 'PROC-01 test role',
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

function proc01AssertNoSupplierBankDetails(TestResponse $response): void
{
    $response->assertOk();

    expect($response->content())->not->toContain('Private Bank')
        ->and($response->content())->not->toContain('Private Supplier Ltd')
        ->and($response->content())->not->toContain('1234567890');
}

/**
 * @return array<string, mixed>
 */
function proc01DirectBillPayload(Supplier $supplier, string $number = 'SUP-INV-001', string $amount = '1250.50'): array
{
    return [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'supplier_invoice_number' => $number,
        'reference' => $number,
        'bill_type' => 'direct',
        'issue_date' => today()->toDateString(),
        'payment_terms_days' => 7,
        'purpose' => 'expense.software',
        'notes' => 'Annual licence',
        'items' => [[
            'description' => 'Annual licence',
            'quantity' => 1,
            'unit_cost' => $amount,
            'tax_rate' => '0.0000',
            'tax_recoverable' => true,
            'additional_nonrecoverable_tax' => '0.0000',
            'freight' => '0.0000',
        ]],
    ];
}

function proc01ConfirmedGrn(Supplier $supplier, User $actor, int $quantity = 10, string $unitCost = '500.0000'): GoodsReceivedNote
{
    $line = app(PurchaseOrderCalculator::class)->line($unitCost, $quantity, '0.0000');
    $total = Money::ofKobo($line['total_kobo'])->toDecimal();
    $grn = GoodsReceivedNote::create([
        'supplier_id' => $supplier->id,
        'store_id' => Store::create(['name' => 'PROC-01 Store', 'is_active' => true])->id,
        'status' => 'confirmed',
        'received_by_id' => $actor->id,
        'confirmed_by_id' => $actor->id,
        'received_date' => today(),
        'subtotal' => Money::ofKobo($line['subtotal_kobo'])->toDecimal(),
        'landed_cost_total' => Money::ofKobo($line['subtotal_kobo'])->toDecimal(),
        'total' => $total,
    ]);

    $grn->items()->create([
        'product_id' => Product::factory()->create()->id,
        'quantity' => $quantity,
        'accepted_quantity' => $quantity,
        'unit_cost' => $unitCost,
        'line_subtotal' => Money::ofKobo($line['subtotal_kobo'])->toDecimal(),
        'landed_cost' => Money::ofKobo($line['subtotal_kobo'])->toDecimal(),
        'total_amount' => $total,
    ]);

    app(SupplierPayableService::class)->recordGrn($grn);

    return $grn;
}

it('seeds narrow procurement roles without broadening custom roles', function () {
    $storekeeper = Role::where('name', 'storekeeper')->firstOrFail();

    expect($storekeeper->hasPermission('commerce.grn.view'))->toBeTrue()
        ->and($storekeeper->hasPermission('commerce.grn.manage'))->toBeTrue()
        ->and($storekeeper->hasPermission('commerce.grn.confirm'))->toBeTrue()
        ->and($storekeeper->hasPermission('accounting.vouchers.manage'))->toBeFalse()
        ->and(Role::where('name', 'finance_manager')->firstOrFail()->hasPermission('accounting.supplier-wht.remit'))->toBeTrue();

    $custom = Role::create([
        'name' => 'proc01_custom',
        'label' => 'Custom procurement role',
        'guard' => 'admin',
        'is_system' => false,
    ]);
    $view = Permission::where('name', 'accounting.suppliers.view')->firstOrFail();
    $custom->permissions()->attach($view->id);

    $this->seed(RbacSeeder::class);

    expect($custom->fresh()->permissions()->pluck('name')->all())->toBe(['accounting.suppliers.view']);
});

it('does not expose supplier banking details to narrow procurement viewers', function () {
    proc01AdminWithPermissions([
        'accounting.suppliers.view',
        'accounting.bills.manage',
        'accounting.vouchers.manage',
        'commerce.grn.view',
        'commerce.grn.manage',
    ]);
    Supplier::create([
        'name' => 'Sensitive Banking Supplier',
        'bank_details' => ['bank_name' => 'Private Bank', 'account_name' => 'Private Supplier Ltd', 'account_number' => '1234567890'],
        'bank_details_status' => 'pending',
    ]);

    proc01AssertNoSupplierBankDetails($this->get(route('admin.accounting.suppliers.index')));
    proc01AssertNoSupplierBankDetails($this->get(route('admin.accounting.bills.create')));
    proc01AssertNoSupplierBankDetails($this->get(route('admin.accounting.vouchers.create')));
    proc01AssertNoSupplierBankDetails($this->get(route('admin.commerce.grn.create')));
});

it('records a supplier bill draft atomically and replays its client idempotency key', function () {
    $maker = proc01AdminWithPermissions(['accounting.bills.manage']);
    $approver = proc01AdminWithPermissions(['accounting.bills.approve']);
    $supplier = Supplier::create(['name' => 'PROC-01 Supplier', 'status' => 'active']);
    $payload = proc01DirectBillPayload($supplier);

    $this->actingAs($maker, 'admin')->post(route('admin.accounting.bills.store'), $payload)->assertRedirect(route('admin.accounting.bills.show', Invoice::sole()));
    $this->actingAs($maker, 'admin')->post(route('admin.accounting.bills.store'), $payload)->assertRedirect(route('admin.accounting.bills.show', Invoice::sole()));

    $invoice = Invoice::sole();

    expect($invoice->supplier_id)->toBe($supplier->id)
        ->and($invoice->amount)->toBe('1250.5000')
        ->and($invoice->status)->toBe('draft')
        ->and(JournalEntry::count())->toBe(0)
        ->and(app(LedgerService::class)->supplierBalance($supplier->id, 'payable.suppliers'))->toBe('0.00');

    $this->actingAs($maker, 'admin')->post(route('admin.accounting.bills.submit', $invoice))->assertRedirect();
    $this->actingAs($approver, 'admin')->post(route('admin.accounting.bills.approve', $invoice))->assertRedirect();
    $this->actingAs($maker, 'admin')->post(route('admin.accounting.bills.post', $invoice))->assertRedirect();

    $journal = JournalEntry::where('idempotency_key', 'supplier.bill.posted:'.$invoice->id)->sole();

    expect($journal->lines->pluck('supplier_id')->unique()->all())->toBe([$supplier->id])
        ->and(app(LedgerService::class)->supplierBalance($supplier->id, 'payable.suppliers'))->toBe('1250.50');

    $this->actingAs($maker, 'admin')->post(route('admin.accounting.bills.store'), [
        ...$payload,
        'supplier_invoice_number' => 'SUP-INV-002',
        'items' => [[...$payload['items'][0], 'unit_cost' => '900.00']],
    ])->assertSessionHasErrors('error');

    expect(Invoice::count())->toBe(1)
        ->and(JournalEntry::count())->toBe(1);
});

it('does not post inventory or payables when a stock bill is only drafted', function () {
    $maker = proc01AdminWithPermissions(['accounting.bills.manage']);
    $supplier = Supplier::create(['name' => 'Inventory Bill Supplier']);
    $grn = proc01ConfirmedGrn($supplier, $maker, 1, '500.0000');
    $grnItem = $grn->items()->sole();
    $draft = app(SupplierInvoiceService::class)->create([
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'supplier_invoice_number' => 'STOCK-DRAFT-001',
        'bill_type' => 'stock',
        'issue_date' => today()->toDateString(),
        'payment_terms_days' => 7,
        'items' => [[
            'product_id' => $grnItem->product_id,
            'description' => 'Stock item',
            'quantity' => 1,
            'unit_cost' => '500.0000',
            'tax_rate' => '0.0000',
            'tax_recoverable' => true,
            'additional_nonrecoverable_tax' => '0.0000',
            'freight' => '0.0000',
            'allocations' => [[
                'goods_received_note_item_id' => $grnItem->id,
                'allocated_quantity' => 1,
            ]],
        ]],
    ], $maker);

    expect($draft->status)->toBe('draft')
        ->and(Invoice::count())->toBe(1)
        ->and(JournalEntry::count())->toBe(1)
        ->and(SupplierPayable::count())->toBe(1);

    expect(fn () => app(SupplierInvoiceService::class)->submit($draft, $maker))
        ->toThrow(InvalidProcurementStateException::class);
});

it('settles only the outstanding supplier and GRN balances through the controlled workflow', function () {
    $maker = proc01AdminWithPermissions(['accounting.supplier-payments.prepare']);
    $approver = proc01AdminWithPermissions(['accounting.supplier-payments.approve']);
    $confirmer = proc01AdminWithPermissions(['accounting.supplier-payments.confirm']);
    $supplier = Supplier::create(['name' => 'Payment Supplier']);
    $grn = proc01ConfirmedGrn($supplier, $maker);
    $payable = SupplierPayable::where('source_id', $grn->id)->sole();
    $cash = Account::where('code', '1000')->firstOrFail();
    $service = app(SupplierPaymentService::class);
    $data = [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'account_id' => $cash->id,
        'amount' => '1500.00',
        'payment_method' => 'bank_transfer',
        'description' => 'Partial GRN settlement',
        'payment_date' => today()->toDateString(),
        'allocations' => [['supplier_payable_id' => $payable->id, 'amount' => '1500.00']],
    ];
    $payment = $service->create($data, $maker);

    expect($payment->status)->toBe('draft')
        ->and($payable->fresh()->outstandingKobo())->toBe(500_000)
        ->and(JournalEntry::count())->toBe(1);

    $service->submit($payment, $maker);
    $approved = $service->approve($payment->fresh(), $approver);

    expect($approved->status)->toBe('approved')
        ->and($payable->fresh()->outstandingKobo())->toBe(500_000)
        ->and(JournalEntry::count())->toBe(1);

    $confirmation = [
        'idempotency_key' => (string) Str::uuid(),
        'payment_reference' => 'PROC01-PAY-001',
    ];
    $paid = $service->confirm($approved, $confirmation, $confirmer);
    $service->confirm($paid, $confirmation, $confirmer);
    $journal = JournalEntry::findOrFail($paid->journal_entry_id);

    expect($paid->status)->toBe('paid')
        ->and($journal->lines->pluck('supplier_id')->unique()->all())->toBe([$supplier->id])
        ->and(app(LedgerService::class)->supplierBalance($supplier->id, 'payable.suppliers'))->toBe('3500.00')
        ->and($payable->fresh()->outstandingKobo())->toBe(350_000)
        ->and(app(SupplierPaymentVoucherService::class)->outstandingGrns()->firstWhere('id', $grn->id)['outstanding'])->toBe('3500.00');

    expect(fn () => $service->create([
        ...$data,
        'idempotency_key' => (string) Str::uuid(),
        'amount' => '3600.00',
        'allocations' => [['supplier_payable_id' => $payable->id, 'amount' => '3600.00']],
    ], $maker))->toThrow(InvalidProcurementStateException::class);

    expect(PaymentVoucher::count())->toBe(1)
        ->and(JournalEntry::count())->toBe(2);
});

it('rejects non-cash paying accounts and allocations from another supplier', function () {
    $maker = proc01AdminWithPermissions(['accounting.supplier-payments.prepare']);
    $supplier = Supplier::create(['name' => 'Payment Supplier']);
    $otherSupplier = Supplier::create(['name' => 'Other Supplier']);
    $grn = proc01ConfirmedGrn($otherSupplier, $maker);
    $payable = SupplierPayable::where('source_id', $grn->id)->sole();
    $inventory = Account::where('code', '1400')->firstOrFail();
    $service = app(SupplierPaymentService::class);
    $data = [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'account_id' => $inventory->id,
        'amount' => '100.00',
        'payment_method' => 'bank_transfer',
        'description' => 'Invalid settlement',
        'payment_date' => today()->toDateString(),
        'allocations' => [['supplier_payable_id' => $payable->id, 'amount' => '100.00']],
    ];

    expect(fn () => $service->create($data, $maker))->toThrow(InvalidProcurementStateException::class)
        ->and(fn () => $service->create([...$data, 'idempotency_key' => (string) Str::uuid(), 'account_id' => Account::where('code', '1000')->value('id')], $maker))->toThrow(InvalidProcurementStateException::class)
        ->and(PaymentVoucher::count())->toBe(0);
});

it('rolls back a direct expense voucher when ledger posting fails', function () {
    $admin = proc01AdminWithPermissions(['accounting.vouchers.manage']);
    $supplier = Supplier::create(['name' => 'Closed Period Supplier']);
    proc01ConfirmedGrn($supplier, $admin);
    $cash = Account::where('code', '1000')->firstOrFail();
    FiscalPeriod::query()->update(['status' => 'closed']);

    $this->post(route('admin.accounting.vouchers.store'), [
        'idempotency_key' => (string) Str::uuid(),
        'expense_purpose' => 'expense.admin',
        'account_id' => $cash->id,
        'amount' => '100.00',
        'description' => 'Must roll back',
        'paid_at' => today()->toDateString(),
    ])->assertSessionHasErrors('error');

    expect(PaymentVoucher::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(1);
});

it('derives dashboard payables from the supplier ledger control', function () {
    $admin = proc01AdminWithPermissions(['accounting.dashboard.view']);
    $supplier = Supplier::create(['name' => 'Dashboard Supplier']);
    proc01ConfirmedGrn($supplier, $admin, 2, '750.0000');

    $this->get(route('admin.accounting.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/accounting/dashboard')
            ->where('accountsPayable', '1500.00'));
});

it('tags manually posted supplier journals and preserves tags on reversal', function () {
    $supplier = Supplier::create(['name' => 'Dimension Supplier']);
    $ledger = app(LedgerService::class);
    $entry = $ledger->post(new JournalPayload(
        date: now(),
        memo: 'Supplier opening payable',
        lines: [
            JournalLine::debit('expense.admin', '200.00', supplierId: $supplier->id),
            JournalLine::credit('payable.suppliers', '200.00', supplierId: $supplier->id),
        ],
        idempotencyKey: 'proc01:supplier:opening',
    ));

    $reversal = $ledger->reverse($entry, 'Opening payable corrected');

    expect($reversal->lines->pluck('supplier_id')->unique()->all())->toBe([$supplier->id])
        ->and($ledger->supplierBalance($supplier->id, 'payable.suppliers'))->toBe('0.00');
});
