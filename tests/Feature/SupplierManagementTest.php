<?php

use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\GoodsReceivedNote;
use App\Models\Invoice;
use App\Models\PaymentVoucher;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierPayable;
use App\Models\User;
use App\Services\SupplierPayableService;
use App\Services\SupplierPaymentService;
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

function sup02Admin(array $permissions): User
{
    $admin = User::factory()->admin()->create();
    $role = Role::create([
        'name' => 'sup02_'.Str::lower(Str::random(10)),
        'label' => 'SUP-02 test role',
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

function sup02SupplierPayload(array $overrides = []): array
{
    return [
        'code' => 'SUP-'.strtoupper(Str::random(8)),
        'name' => 'SUP-02 Supplier',
        'legal_name' => 'SUP-02 Supplier Limited',
        'contact_person' => 'Ada Buyer',
        'email' => 'ada@supplier.test',
        'phone' => '+2348000000000',
        'address' => '1 Procurement Way',
        'tax_id' => 'TIN123456',
        'status' => 'active',
        'payment_terms_days' => 45,
        'credit_limit' => '500000.0000',
        'default_vat_rate' => '0.0750',
        'default_wht_rate' => '0.0500',
        'bank_details' => [
            'bank_name' => 'Supplier Bank',
            'account_name' => 'SUP-02 Supplier Limited',
            'account_number' => '1234567890',
        ],
        ...$overrides,
    ];
}

/**
 * @return array<string, mixed>
 */
function sup02DirectBillPayload(Supplier $supplier, string $number, string $amount, string $issueDate, int $paymentTermsDays = 30): array
{
    return [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'supplier_invoice_number' => $number,
        'reference' => $number,
        'bill_type' => 'direct',
        'issue_date' => $issueDate,
        'payment_terms_days' => $paymentTermsDays,
        'purpose' => 'expense.admin',
        'items' => [[
            'description' => 'Supplier service',
            'quantity' => 1,
            'unit_cost' => $amount,
            'tax_rate' => '0.0000',
            'tax_recoverable' => true,
            'additional_nonrecoverable_tax' => '0.0000',
            'freight' => '0.0000',
        ]],
    ];
}

function sup02PaySupplier(Supplier $supplier, Account $account, User $maker, User $approver, User $confirmer, string $amount, array $allocations): PaymentVoucher
{
    $service = app(SupplierPaymentService::class);
    $payment = $service->create([
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'account_id' => $account->id,
        'amount' => $amount,
        'payment_method' => 'bank_transfer',
        'description' => 'Controlled supplier settlement',
        'payment_date' => today()->toDateString(),
        'wht_rate' => '0.0000',
        'allocations' => $allocations,
    ], $maker);
    $service->submit($payment, $maker);

    return $service->confirm($service->approve($payment->fresh(), $approver), [
        'idempotency_key' => (string) Str::uuid(),
        'payment_reference' => 'SUP-PAY-'.strtoupper(Str::random(10)),
    ], $confirmer);
}

it('creates a complete supplier and encrypts bank details at rest', function () {
    $admin = sup02Admin(['accounting.suppliers.manage', 'accounting.suppliers.banking.view']);
    $payload = sup02SupplierPayload(['code' => 'SUP-002-001']);

    $this->post(route('admin.accounting.suppliers.store'), $payload)
        ->assertRedirect(route('admin.accounting.suppliers.index'));

    $supplier = Supplier::where('code', 'SUP-002-001')->sole();

    expect($supplier->payment_terms_days)->toBe(45)
        ->and($supplier->credit_limit)->toBe('500000.0000')
        ->and($supplier->default_vat_rate)->toBe('0.0750')
        ->and($supplier->default_wht_rate)->toBe('0.0500')
        ->and($supplier->bank_details['account_number'])->toBe('1234567890')
        ->and($supplier->bank_details_status)->toBe('pending')
        ->and($supplier->bank_details_updated_by)->toBe($admin->id);

    $rawBankDetails = (string) DB::table('suppliers')->where('id', $supplier->id)->value('bank_details');
    expect($rawBankDetails)->not->toContain('1234567890')
        ->and($supplier->toArray())->not->toHaveKey('bank_details');

    $audit = ActivityLog::where('action', 'supplier.created')->sole();
    expect(json_encode($audit->new_values))->not->toContain('1234567890');
});

it('rejects duplicate supplier codes case-insensitively at the service boundary', function () {
    sup02Admin(['accounting.suppliers.manage']);
    $this->post(route('admin.accounting.suppliers.store'), sup02SupplierPayload(['code' => 'SUP-DUP-001']))
        ->assertRedirect(route('admin.accounting.suppliers.index'));

    $this->post(route('admin.accounting.suppliers.store'), sup02SupplierPayload(['code' => 'sup-dup-001']))
        ->assertSessionHasErrors('error');

    expect(Supplier::where('code', 'SUP-DUP-001')->count())->toBe(1);
});

it('requires a different administrator to approve changed bank details and masks audit data', function () {
    $editor = sup02Admin(['accounting.suppliers.manage', 'accounting.suppliers.banking.view', 'accounting.suppliers.banking.approve']);
    $supplier = Supplier::factory()->withBankDetails()->create(['bank_details_updated_by' => $editor->id]);

    $this->put(route('admin.accounting.suppliers.banking.update', $supplier), [
        'bank_details' => [
            'bank_name' => 'New Supplier Bank',
            'account_name' => 'SUP-02 Supplier Limited',
            'account_number' => '9988776655',
        ],
    ])->assertRedirect(route('admin.accounting.suppliers.show', $supplier));

    expect($supplier->fresh()->bank_details_status)->toBe('pending')
        ->and($supplier->fresh()->bank_details_approved_by)->toBeNull();

    $this->post(route('admin.accounting.suppliers.banking.approve', $supplier))->assertSessionHasErrors('error');
    expect($supplier->fresh()->bank_details_status)->toBe('pending');

    $approver = sup02Admin(['accounting.suppliers.banking.approve']);
    $this->post(route('admin.accounting.suppliers.banking.approve', $supplier))
        ->assertRedirect(route('admin.accounting.suppliers.show', $supplier));

    expect($supplier->fresh()->bank_details_status)->toBe('approved')
        ->and($supplier->fresh()->bank_details_approved_by)->toBe($approver->id);

    $bankAudits = ActivityLog::whereIn('action', ['supplier.banking.changed', 'supplier.banking.approved'])->get();
    expect(json_encode($bankAudits->toArray()))->not->toContain('9988776655');
});

it('blocks new bills for inactive suppliers and preparation for blocked suppliers', function () {
    $admin = sup02Admin(['accounting.bills.manage', 'accounting.supplier-payments.prepare']);
    $inactive = Supplier::factory()->inactive()->create();
    $blocked = Supplier::factory()->blocked()->create();
    $payable = SupplierPayable::factory()->create([
        'supplier_id' => $blocked->id,
        'recognized_amount' => '100.0000',
        'outstanding_amount' => '100.0000',
    ]);
    $cash = Account::where('code', '1000')->firstOrFail();

    $this->actingAs($admin, 'admin')->post(
        route('admin.accounting.bills.store'),
        sup02DirectBillPayload($inactive, 'INACTIVE-001', '100.00', today()->toDateString()),
    )->assertSessionHasErrors('supplier_id');

    expect(fn () => app(SupplierPaymentService::class)->create([
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $blocked->id,
        'account_id' => $cash->id,
        'amount' => '100.00',
        'payment_method' => 'bank_transfer',
        'description' => 'Blocked supplier payment',
        'payment_date' => today()->toDateString(),
        'allocations' => [['supplier_payable_id' => $payable->id, 'amount' => '100.00']],
    ], $admin))->toThrow(InvalidProcurementStateException::class)
        ->and(Invoice::count())->toBe(0)
        ->and(PaymentVoucher::count())->toBe(0);
});

it('allows an inactive supplier to settle an existing payable', function () {
    $admin = sup02Admin(['accounting.bills.manage', 'accounting.supplier-payments.prepare']);
    $billApprover = sup02Admin(['accounting.bills.approve']);
    $paymentApprover = sup02Admin(['accounting.supplier-payments.approve']);
    $confirmer = sup02Admin(['accounting.supplier-payments.confirm']);
    $supplier = Supplier::factory()->create();
    $cash = Account::where('code', '1000')->firstOrFail();

    $this->actingAs($admin, 'admin')->post(
        route('admin.accounting.bills.store'),
        sup02DirectBillPayload($supplier, 'INACTIVE-SETTLE-001', '250.00', today()->toDateString()),
    )->assertRedirect(route('admin.accounting.bills.show', Invoice::sole()));
    $bill = Invoice::sole();
    $this->actingAs($admin, 'admin')->post(route('admin.accounting.bills.submit', $bill))->assertRedirect();
    $this->actingAs($billApprover, 'admin')->post(route('admin.accounting.bills.approve', $bill))->assertRedirect();
    $this->actingAs($admin, 'admin')->post(route('admin.accounting.bills.post', $bill))->assertRedirect();
    $supplier->update(['status' => 'inactive']);
    $payable = SupplierPayable::sole();

    sup02PaySupplier($supplier, $cash, $admin, $paymentApprover, $confirmer, '250.00', [
        ['supplier_payable_id' => $payable->id, 'amount' => '250.00'],
    ]);

    expect(app(SupplierPayableService::class)->outstandingKobo($supplier->id))->toBe(0);
});

it('allocates a supplier payment across open payables and ties the statement to the ledger', function () {
    $admin = sup02Admin(['accounting.bills.manage', 'accounting.supplier-payments.prepare', 'accounting.suppliers.view']);
    $billApprover = sup02Admin(['accounting.bills.approve']);
    $paymentApprover = sup02Admin(['accounting.supplier-payments.approve']);
    $confirmer = sup02Admin(['accounting.supplier-payments.confirm']);
    $supplier = Supplier::factory()->create();
    $cash = Account::where('code', '1000')->firstOrFail();

    foreach ([['FIRST-1000', '1000.00', -10, 20], ['SECOND-500', '500.00', -5, 25]] as [$reference, $amount, $issueOffset, $dueOffset]) {
        $this->actingAs($admin, 'admin')->post(
            route('admin.accounting.bills.store'),
            sup02DirectBillPayload(
                $supplier,
                $reference,
                $amount,
                today()->addDays($issueOffset)->toDateString(),
                $dueOffset - $issueOffset,
            ),
        )->assertRedirect(route('admin.accounting.bills.show', Invoice::where('supplier_invoice_number', $reference)->sole()));
        $bill = Invoice::where('supplier_invoice_number', $reference)->sole();
        $this->actingAs($admin, 'admin')->post(route('admin.accounting.bills.submit', $bill))->assertRedirect();
        $this->actingAs($billApprover, 'admin')->post(route('admin.accounting.bills.approve', $bill))->assertRedirect();
        $this->actingAs($admin, 'admin')->post(route('admin.accounting.bills.post', $bill))->assertRedirect();
    }

    $first = SupplierPayable::where('document_number', 'FIRST-1000')->sole();
    $second = SupplierPayable::where('document_number', 'SECOND-500')->sole();
    sup02PaySupplier($supplier, $cash, $admin, $paymentApprover, $confirmer, '1200.00', [
        ['supplier_payable_id' => $first->id, 'amount' => '1000.00'],
        ['supplier_payable_id' => $second->id, 'amount' => '200.00'],
    ]);
    $this->actingAs($admin, 'admin');
    $service = app(SupplierPayableService::class);
    $first = $first->fresh();
    $second = $second->fresh();

    expect($first->status)->toBe('settled')
        ->and($first->outstandingKobo())->toBe(0)
        ->and($second->status)->toBe('partially_settled')
        ->and($second->outstandingKobo())->toBe(30_000)
        ->and($service->outstandingKobo($supplier->id))->toBe(30_000)
        ->and($service->reconcileSupplier($supplier->id)['difference_kobo'])->toBe(0)
        ->and($first->paymentAllocations()->count())->toBe(1)
        ->and($second->paymentAllocations()->count())->toBe(1);

    $this->get(route('admin.accounting.suppliers.show', $supplier))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/accounting/suppliers/show')
            ->where('summary.outstanding_kobo', 30_000)
            ->where('reconciliation.difference_kobo', 0));

    $this->get(route('admin.accounting.suppliers.statement', $supplier))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/accounting/suppliers/statement')
            ->where('statement.current_outstanding_kobo', 30_000)
            ->where('statement.closing_kobo', 30_000));
});

it('records one payable per confirmed GRN and replays without duplication', function () {
    $admin = sup02Admin(['commerce.grn.confirm']);
    $supplier = Supplier::factory()->create(['payment_terms_days' => 21]);
    $grn = GoodsReceivedNote::create([
        'supplier_id' => $supplier->id,
        'store_id' => Store::create(['name' => 'SUP-02 Store', 'is_active' => true])->id,
        'status' => 'confirmed',
        'received_by_id' => $admin->id,
        'confirmed_by_id' => $admin->id,
        'received_date' => today(),
        'payment_terms_days' => 21,
        'subtotal' => '1000.0000',
        'tax_total' => '0.0000',
        'landed_cost_total' => '1000.0000',
        'total' => '1000.0000',
    ]);
    $grn->items()->create([
        'product_id' => Product::factory()->create()->id,
        'quantity' => 4,
        'accepted_quantity' => 4,
        'unit_cost' => '250.0000',
        'line_subtotal' => '1000.0000',
        'landed_cost' => '1000.0000',
        'total_amount' => '1000.0000',
    ]);
    $service = app(SupplierPayableService::class);

    $first = $service->recordGrn($grn);
    $replay = $service->recordGrn($grn);

    expect($replay->id)->toBe($first->id)
        ->and(SupplierPayable::count())->toBe(1)
        ->and($first->outstandingKobo())->toBe(100_000)
        ->and($first->due_date->toDateString())->toBe(today()->addDays(21)->toDateString())
        ->and($service->reconcileSupplier($supplier->id)['difference_kobo'])->toBe(0);
});
