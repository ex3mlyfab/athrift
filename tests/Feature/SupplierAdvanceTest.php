<?php

use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierAdvance;
use App\Models\SupplierAdvanceApplication;
use App\Models\SupplierPayable;
use App\Models\User;
use App\Services\SupplierAdvanceService;
use App\Services\SupplierInvoiceService;
use Athrift\Shared\Domain\Money;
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
function proc06AdminWithPermissions(array $permissions = ['accounting.supplier-advances.view', 'accounting.supplier-advances.manage', 'accounting.supplier-advances.approve', 'accounting.supplier-advances.apply', 'accounting.bills.view', 'accounting.bills.manage', 'accounting.bills.approve']): User
{
    $admin = User::factory()->admin()->create();
    $role = Role::create([
        'name' => 'proc06_'.Str::lower(Str::random(10)),
        'label' => 'PROC-06 test role',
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

function proc06Admin(): User
{
    return proc06AdminWithPermissions();
}

function proc06SuperAdmin(): User
{
    $admin = proc06Admin();
    $role = Role::firstOrCreate(
        ['name' => 'super_admin'],
        ['label' => 'Super Admin',
            'is_system' => true,
            'guard' => 'admin'],
    );
    $admin->roles()->attach($role->id, ['assigned_at' => now()]);
    $admin->load('roles.permissions');

    return $admin;
}

/**
 * @return array<string, mixed>
 */
function proc06AdvancePayload(Supplier $supplier, string $amount = '1000.0000'): array
{
    return [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'account_id' => Account::where('code', '1000')->sole()->id,
        'amount' => $amount,
        'payment_date' => today()->toDateString(),
        'description' => 'Supplier prepayment',
    ];
}

function proc06Payable(User $maker, User $approver, Supplier $supplier, int $amountKobo = 100_000): SupplierPayable
{
    $service = app(SupplierInvoiceService::class);
    $invoice = $service->create([
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'supplier_invoice_number' => 'ADV-INV-'.Str::random(10),
        'bill_type' => 'direct',
        'issue_date' => today()->toDateString(),
        'payment_terms_days' => 14,
        'purpose' => 'expense.software',
        'items' => [[
            'description' => 'Software licence',
            'quantity' => 1,
            'unit_cost' => Money::ofKobo($amountKobo)->toDecimal(),
            'tax_rate' => '0.0000',
            'tax_recoverable' => true,
            'additional_nonrecoverable_tax' => '0.0000',
            'freight' => '0.0000',
        ]],
    ], $maker);
    $service->submit($invoice, $maker);
    $service->approve($invoice->fresh(), $approver);
    $service->post($invoice->fresh(), $approver);

    return SupplierPayable::where('source_id', $invoice->id)->sole();
}

function proc06Advance(User $maker, User $approver, Supplier $supplier, string $amount = '1000.0000'): SupplierAdvance
{
    $service = app(SupplierAdvanceService::class);
    $advance = $service->create(proc06AdvancePayload($supplier, $amount), $maker);
    $service->submit($advance, $maker);

    return $service->approve($advance->fresh(), $approver);
}

function proc06Line(JournalEntry $journal, string $code): ?LedgerLine
{
    $accountId = Account::where('code', $code)->sole()->id;

    return $journal->lines->firstWhere('account_id', $accountId);
}

it('keeps prepayments out of AP and enforces independent approval even for super admins', function () {
    $maker = proc06Admin();
    $approver = proc06Admin();
    $supplier = Supplier::factory()->create(['status' => 'active']);
    $service = app(SupplierAdvanceService::class);
    $payload = proc06AdvancePayload($supplier);
    $draft = $service->create($payload, $maker);
    $replay = $service->create($payload, $maker);

    expect($draft->status)->toBe('draft')
        ->and($replay->id)->toBe($draft->id)
        ->and($draft->supplier_snapshot)->not->toHaveKey('bank_details')
        ->and(JournalEntry::count())->toBe(0)
        ->and(SupplierPayable::count())->toBe(0);

    $service->submit($draft, $maker);

    expect(fn () => $service->approve($draft->fresh(), $maker))
        ->toThrow(InvalidProcurementStateException::class, 'different administrator');

    $superAdmin = proc06SuperAdmin();
    $own = $service->create(proc06AdvancePayload($supplier), $superAdmin);
    $service->submit($own, $superAdmin);

    expect(fn () => $service->approve($own->fresh(), $superAdmin))
        ->toThrow(InvalidProcurementStateException::class, 'different administrator');

    $paid = $service->approve($draft->fresh(), $approver);
    $journal = JournalEntry::where('idempotency_key', 'supplier.advance.prepayment:'.$draft->id)->sole();

    expect($paid->status)->toBe('paid')
        ->and($paid->availableKobo())->toBe(100_000)
        ->and(proc06Line($journal, '1500')->type)->toBe('debit')
        ->and(proc06Line($journal, '1500')->amount)->toBe('1000.0000')
        ->and(proc06Line($journal, '1000')->type)->toBe('credit')
        ->and(proc06Line($journal, '2000'))->toBeNull()
        ->and($service->reconcileSupplier($supplier->id)['difference_kobo'])->toBe(0);
});

it('applies an advance only to the named same-supplier payable without moving cash', function () {
    $maker = proc06Admin();
    $approver = proc06Admin();
    $supplier = Supplier::factory()->create();
    $first = proc06Payable($maker, $approver, $supplier, 40_000);
    $selected = proc06Payable($maker, $approver, $supplier, 60_000);
    $otherSupplier = Supplier::factory()->create();
    $foreign = proc06Payable($maker, $approver, $otherSupplier, 60_000);
    $advance = proc06Advance($maker, $approver, $supplier);
    $service = app(SupplierAdvanceService::class);
    $payload = [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_payable_id' => $selected->id,
        'amount' => '600.0000',
    ];

    expect(fn () => $service->apply($advance, [...$payload, 'supplier_payable_id' => $foreign->id], $approver))
        ->toThrow(InvalidProcurementStateException::class, 'same supplier');

    $application = $service->apply($advance, $payload, $approver);
    $replay = $service->apply($advance->fresh(), $payload, $approver);
    $journal = JournalEntry::where('idempotency_key', 'supplier.advance.application:'.$application->id)->sole();

    expect($replay->id)->toBe($application->id)
        ->and(SupplierAdvanceApplication::count())->toBe(1)
        ->and($first->fresh()->outstandingKobo())->toBe(40_000)
        ->and($selected->fresh()->outstandingKobo())->toBe(0)
        ->and($selected->fresh()->status)->toBe('settled')
        ->and(Invoice::where('supplier_invoice_number', $selected->document_number)->sole()->status)->toBe('paid')
        ->and($advance->fresh()->availableKobo())->toBe(40_000)
        ->and($advance->fresh()->status)->toBe('partially_applied')
        ->and(proc06Line($journal, '2000')->type)->toBe('debit')
        ->and(proc06Line($journal, '1500')->type)->toBe('credit')
        ->and(proc06Line($journal, '1000'))->toBeNull()
        ->and($service->reconcileSupplier($supplier->id)['difference_kobo'])->toBe(0);

    expect(fn () => $service->apply($advance->fresh(), [...$payload, 'amount' => '600.0100'], $approver))
        ->toThrow(IdempotencyConflictException::class);
});

it('rejects stale last-balance applications and payable over-allocation', function () {
    $maker = proc06Admin();
    $approver = proc06Admin();
    $supplier = Supplier::factory()->create();
    $payable = proc06Payable($maker, $approver, $supplier);
    $advance = proc06Advance($maker, $approver, $supplier);
    $staleOne = $advance;
    $staleTwo = $advance;
    $service = app(SupplierAdvanceService::class);

    $service->apply($staleOne, [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_payable_id' => $payable->id,
        'amount' => '600.0000',
    ], $approver);
    $service->apply($staleTwo, [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_payable_id' => $payable->id,
        'amount' => '400.0000',
    ], $approver);

    expect($advance->fresh()->availableKobo())->toBe(0)
        ->and($advance->fresh()->status)->toBe('applied')
        ->and($payable->fresh()->outstandingKobo())->toBe(0);

    expect(fn () => $service->apply($staleOne, [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_payable_id' => $payable->id,
        'amount' => '0.0100',
    ], $approver))->toThrow(InvalidProcurementStateException::class, 'available balance');

    $smallPayable = proc06Payable($maker, $approver, $supplier, 10_000);
    $newAdvance = proc06Advance($maker, $approver, $supplier);

    expect(fn () => $service->apply($newAdvance, [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_payable_id' => $smallPayable->id,
        'amount' => '100.0100',
    ], $approver))->toThrow(InvalidProcurementStateException::class, 'payable outstanding balance');

    expect($newAdvance->fresh()->availableKobo())->toBe(100_000)
        ->and($smallPayable->fresh()->outstandingKobo())->toBe(10_000);
});

it('caps refunds at the unapplied balance and reconciles the append-only register', function () {
    $maker = proc06Admin();
    $approver = proc06Admin();
    $supplier = Supplier::factory()->create();
    $payable = proc06Payable($maker, $approver, $supplier);
    $advance = proc06Advance($maker, $approver, $supplier);
    $service = app(SupplierAdvanceService::class);
    $service->apply($advance, [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_payable_id' => $payable->id,
        'amount' => '300.0000',
    ], $approver);
    $payload = [
        'idempotency_key' => (string) Str::uuid(),
        'account_id' => Account::where('code', '1000')->sole()->id,
        'amount' => '500.0000',
        'reason' => 'Unused prepayment returned',
    ];
    $refund = $service->refund($advance, $payload, $approver);
    $replay = $service->refund($advance->fresh(), $payload, $approver);
    $journal = JournalEntry::where('idempotency_key', 'supplier.advance.refund:'.$refund->id)->sole();

    expect($replay->id)->toBe($refund->id)
        ->and($advance->fresh()->availableKobo())->toBe(20_000)
        ->and($advance->fresh()->status)->toBe('partially_refunded')
        ->and(proc06Line($journal, '1000')->type)->toBe('debit')
        ->and(proc06Line($journal, '1500')->type)->toBe('credit')
        ->and($service->reconcileSupplier($supplier->id))->toBe([
            'register_kobo' => 20_000,
            'ledger_kobo' => 20_000,
            'difference_kobo' => 0,
        ]);

    expect(fn () => $service->refund($advance->fresh(), [...$payload, 'idempotency_key' => (string) Str::uuid(), 'amount' => '200.0100'], $approver))
        ->toThrow(InvalidProcurementStateException::class, 'unapplied supplier advance balance');

    $service->refund($advance->fresh(), [...$payload, 'idempotency_key' => (string) Str::uuid(), 'amount' => '200.0000'], $approver);

    expect($advance->fresh()->availableKobo())->toBe(0)
        ->and($advance->fresh()->status)->toBe('refunded')
        ->and($service->reconcileSupplier($supplier->id)['difference_kobo'])->toBe(0);

    expect(fn () => $service->refund($advance->fresh(), [...$payload, 'idempotency_key' => 'supplier.advance.prepayment:'.$advance->id], $approver))
        ->toThrow(IdempotencyConflictException::class);
});

it('cancels only unapproved advances and rejects inactive suppliers for new prepayments', function () {
    $maker = proc06Admin();
    $approver = proc06Admin();
    $supplier = Supplier::factory()->create(['status' => 'active']);
    $service = app(SupplierAdvanceService::class);
    $draft = $service->create(proc06AdvancePayload($supplier), $maker);
    $cancelled = $service->cancel($draft, $maker, 'Supplier changed bank details');

    expect($cancelled->status)->toBe('cancelled')
        ->and(JournalEntry::count())->toBe(0);

    $supplier->update(['status' => 'inactive']);

    expect(fn () => $service->create(proc06AdvancePayload($supplier), $maker))
        ->toThrow(InvalidProcurementStateException::class, 'active supplier');

    $supplier->update(['status' => 'active']);
    $paid = proc06Advance($maker, $approver, $supplier);

    expect(fn () => $service->cancel($paid, $maker, 'Too late'))
        ->toThrow(InvalidProcurementStateException::class, 'unapproved');
});

it('gates advance routes by exact capability and renders the register and detail pages', function () {
    $viewer = proc06AdminWithPermissions(['accounting.supplier-advances.view']);
    $manager = proc06AdminWithPermissions(['accounting.supplier-advances.manage']);
    $approver = proc06AdminWithPermissions(['accounting.supplier-advances.view', 'accounting.supplier-advances.approve']);
    $supplier = Supplier::factory()->create();
    $advance = proc06Advance($manager, $approver, $supplier);

    $this->actingAs($viewer, 'admin')
        ->get(route('admin.accounting.supplier-advances.index'))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->component('admin/accounting/supplier-advances/index'));
    $this->actingAs($viewer, 'admin')
        ->get(route('admin.accounting.supplier-advances.show', $advance))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->component('admin/accounting/supplier-advances/show'));
    $this->actingAs($viewer, 'admin')
        ->get(route('admin.accounting.supplier-advances.create'))
        ->assertForbidden();
    $this->actingAs($manager, 'admin')
        ->get(route('admin.accounting.supplier-advances.index'))
        ->assertForbidden();
    $this->actingAs($manager, 'admin')
        ->post(route('admin.accounting.supplier-advances.store'), proc06AdvancePayload($supplier))
        ->assertRedirect(route('admin.accounting.supplier-advances.show', SupplierAdvance::where('supplier_id', $supplier->id)->latest()->firstOrFail()))
        ->assertSessionHasNoErrors();
});

it('protects register entries and applications from mutation or deletion', function () {
    $maker = proc06Admin();
    $approver = proc06Admin();
    $supplier = Supplier::factory()->create();
    $payable = proc06Payable($maker, $approver, $supplier);
    $advance = proc06Advance($maker, $approver, $supplier);
    $service = app(SupplierAdvanceService::class);
    $application = $service->apply($advance, [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_payable_id' => $payable->id,
        'amount' => '100.0000',
    ], $approver);
    $entry = $advance->transactions()->where('type', 'prepayment')->sole();

    expect(fn () => $entry->update(['amount' => '1.0000']))
        ->toThrow(InvalidProcurementStateException::class, 'append-only')
        ->and(fn () => $entry->delete())->toThrow(InvalidProcurementStateException::class, 'cannot be deleted')
        ->and(fn () => $application->update(['amount' => '1.0000']))
        ->toThrow(InvalidProcurementStateException::class, 'append-only')
        ->and(fn () => $application->delete())->toThrow(InvalidProcurementStateException::class, 'cannot be deleted');
});

it('gates approval application and refund routes by their exact capabilities', function () {
    $maker = proc06AdminWithPermissions(['accounting.supplier-advances.manage']);
    $approver = proc06AdminWithPermissions(['accounting.supplier-advances.view', 'accounting.supplier-advances.approve', 'accounting.bills.view', 'accounting.bills.manage', 'accounting.bills.approve']);
    $applier = proc06AdminWithPermissions(['accounting.supplier-advances.view', 'accounting.supplier-advances.apply']);
    $billMaker = proc06Admin();
    $supplier = Supplier::factory()->create();
    $payable = proc06Payable($billMaker, $approver, $supplier);
    $service = app(SupplierAdvanceService::class);
    $advance = $service->create(proc06AdvancePayload($supplier), $maker);
    $service->submit($advance, $maker);

    $this->actingAs($maker, 'admin')
        ->post(route('admin.accounting.supplier-advances.approve', $advance))
        ->assertForbidden();
    $this->actingAs($approver, 'admin')
        ->post(route('admin.accounting.supplier-advances.approve', $advance))
        ->assertRedirect(route('admin.accounting.supplier-advances.show', $advance));
    $this->actingAs($approver, 'admin')
        ->post(route('admin.accounting.supplier-advances.apply', $advance), [
            'idempotency_key' => (string) Str::uuid(),
            'supplier_payable_id' => $payable->id,
            'amount' => '100.0000',
        ])
        ->assertForbidden();
    $this->actingAs($applier, 'admin')
        ->post(route('admin.accounting.supplier-advances.apply', $advance), [
            'idempotency_key' => (string) Str::uuid(),
            'supplier_payable_id' => $payable->id,
            'amount' => '100.0000',
        ])
        ->assertRedirect(route('admin.accounting.supplier-advances.show', $advance))
        ->assertSessionHasNoErrors();
    $this->actingAs($applier, 'admin')
        ->post(route('admin.accounting.supplier-advances.refund', $advance), [
            'idempotency_key' => (string) Str::uuid(),
            'account_id' => Account::where('code', '1000')->sole()->id,
            'amount' => '100.0000',
            'reason' => 'Unused balance returned',
        ])
        ->assertRedirect(route('admin.accounting.supplier-advances.show', $advance))
        ->assertSessionHasNoErrors();

    expect($advance->fresh()->availableKobo())->toBe(80_000)
        ->and($payable->fresh()->outstandingKobo())->toBe(90_000)
        ->and(app(SupplierAdvanceService::class)->reconcileSupplier($supplier->id)['difference_kobo'])->toBe(0);
});

it('validates advance input and keeps failed requests financially inert', function () {
    $manager = proc06AdminWithPermissions(['accounting.supplier-advances.manage']);
    $supplier = Supplier::factory()->create();
    $payload = proc06AdvancePayload($supplier);

    $this->actingAs($manager, 'admin')
        ->post(route('admin.accounting.supplier-advances.store'), [...$payload, 'amount' => '0.0000'])
        ->assertSessionHasErrors('amount');
    $this->actingAs($manager, 'admin')
        ->post(route('admin.accounting.supplier-advances.store'), [...$payload, 'account_id' => Account::where('code', '1500')->sole()->id])
        ->assertSessionHasErrors('account_id');

    expect(SupplierAdvance::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0);
});
