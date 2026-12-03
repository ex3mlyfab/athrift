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
use App\Models\SupplierCredit;
use App\Models\SupplierCreditApplication;
use App\Models\SupplierPayable;
use App\Models\User;
use App\Services\SupplierAdvanceService;
use App\Services\SupplierCreditService;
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
function proc07Admin(array $permissions = ['accounting.supplier-credits.view', 'accounting.supplier-credits.manage', 'accounting.supplier-credits.approve', 'accounting.supplier-credits.apply', 'accounting.supplier-advances.manage', 'accounting.supplier-advances.approve', 'accounting.bills.view', 'accounting.bills.manage', 'accounting.bills.approve']): User
{
    $admin = User::factory()->admin()->create();
    $role = Role::create([
        'name' => 'proc07_'.Str::lower(Str::random(10)),
        'label' => 'PROC-07 test role',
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

function proc07Invoice(Supplier $supplier, User $maker, int $amountKobo = 100_000, int $taxKobo = 0): Invoice
{
    $invoice = Invoice::factory()->create([
        'supplier_id' => $supplier->id,
        'status' => 'posted',
        'amount' => Money::ofKobo($amountKobo)->toDecimal(),
        'subtotal' => Money::ofKobo($amountKobo - $taxKobo)->toDecimal(),
        'tax_total' => Money::ofKobo($taxKobo)->toDecimal(),
        'landed_cost_total' => Money::ofKobo($amountKobo - $taxKobo)->toDecimal(),
        'prepared_by' => $maker->id,
    ]);
    $invoice->items()->create([
        'line_number' => 1,
        'description' => 'Credited stock purchase',
        'quantity' => 10,
        'unit_cost' => Money::ofKobo(intdiv($amountKobo - $taxKobo, 10))->toDecimal(),
        'tax_rate' => '0.0000',
        'tax_recoverable' => true,
        'line_subtotal' => Money::ofKobo($amountKobo - $taxKobo)->toDecimal(),
        'tax_amount' => Money::ofKobo($taxKobo)->toDecimal(),
        'nonrecoverable_tax_amount' => '0.0000',
        'freight_amount' => '0.0000',
        'landed_cost' => Money::ofKobo($amountKobo - $taxKobo)->toDecimal(),
        'total_amount' => Money::ofKobo($amountKobo)->toDecimal(),
        'variance_amount' => '0.0000',
    ]);

    return $invoice;
}

/**
 * @return array<string, mixed>
 */
function proc07CreditPayload(Invoice $invoice, string $amount = '600.0000', int $quantity = 1): array
{
    return [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $invoice->supplier_id,
        'supplier_credit_number' => 'CRD-'.Str::random(12),
        'type' => 'price_credit',
        'source_id' => $invoice->id,
        'credit_date' => today()->toDateString(),
        'reason' => 'Supplier price adjustment',
        'items' => [[
            'invoice_item_id' => $invoice->items()->sole()->id,
            'quantity' => $quantity,
            'unit_amount' => $amount,
        ]],
    ];
}

function proc07ApprovedCredit(User $maker, User $approver, Supplier $supplier, int $invoiceKobo = 100_000): SupplierCredit
{
    $invoice = proc07Invoice($supplier, $maker, $invoiceKobo);
    $service = app(SupplierCreditService::class);
    $credit = $service->create(proc07CreditPayload($invoice), $maker);
    $service->submit($credit, $maker);

    return $service->approve($credit->fresh(), [], $approver);
}

function proc07Payable(User $maker, User $approver, Supplier $supplier, int $amountKobo = 100_000): SupplierPayable
{
    $service = app(SupplierInvoiceService::class);
    $invoice = $service->create([
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'supplier_invoice_number' => 'CRD-INV-'.Str::random(10),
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

function proc07Line(JournalEntry $journal, string $code): ?LedgerLine
{
    $accountId = Account::where('code', $code)->sole()->id;

    return $journal->lines->firstWhere('account_id', $accountId);
}

it('keeps price credits out of inventory and enforces independent approval', function () {
    $maker = proc07Admin();
    $approver = proc07Admin();
    $supplier = Supplier::factory()->create(['status' => 'active']);
    $invoice = proc07Invoice($supplier, $maker, 107_500, 7_500);
    $service = app(SupplierCreditService::class);
    $payload = proc07CreditPayload($invoice, '200.0000', 2);
    $draft = $service->create($payload, $maker);
    $replay = $service->create($payload, $maker);

    expect($draft->status)->toBe('draft')
        ->and($draft->amountKobo())->toBe(40_000)
        ->and($draft->items()->sole()->vatKobo())->toBe(2_791)
        ->and($draft->source_snapshot)->not->toHaveKey('bank_details')
        ->and($replay->id)->toBe($draft->id)
        ->and(JournalEntry::count())->toBe(0);

    $service->submit($draft, $maker);

    expect(fn () => $service->approve($draft->fresh(), [], $maker))
        ->toThrow(InvalidProcurementStateException::class, 'different administrator');

    $approved = $service->approve($draft->fresh(), [], $approver);
    $journal = JournalEntry::where('idempotency_key', 'supplier.credit.approved:'.$draft->id)->sole();

    expect($approved->status)->toBe('approved')
        ->and($approved->availableKobo())->toBe(40_000)
        ->and(proc07Line($journal, '1500')->type)->toBe('debit')
        ->and(proc07Line($journal, '1150')->type)->toBe('credit')
        ->and(proc07Line($journal, '1150')->amount)->toBe('27.9100')
        ->and(proc07Line($journal, '5700')->amount)->toBe('372.0900')
        ->and(proc07Line($journal, '1400'))->toBeNull()
        ->and($service->reconcileSupplier($supplier->id)['difference_kobo'])->toBe(0);
});

it('reserves source capacity for pending credits and requires a recorded override', function () {
    $maker = proc07Admin();
    $approver = proc07Admin();
    $supplier = Supplier::factory()->create(['status' => 'active']);
    $invoice = proc07Invoice($supplier, $maker);
    $service = app(SupplierCreditService::class);
    $first = $service->create(proc07CreditPayload($invoice, '400.0000'), $maker);
    $service->submit($first, $maker);
    $second = $service->create(proc07CreditPayload($invoice, '600.0000'), $maker);
    $service->submit($second, $maker);
    $service->approve($first->fresh(), [], $approver);
    $third = $service->create(proc07CreditPayload($invoice, '200.0000'), $maker);
    $service->submit($third, $maker);

    expect(fn () => $service->approve($third->fresh(), [], $approver))
        ->toThrow(InvalidProcurementStateException::class, 'override reason');

    $approved = $service->approve($third->fresh(), ['override_reason' => 'Commercial settlement approved by finance'], $approver);

    expect($approved->override_reason)->toBe('Commercial settlement approved by finance')
        ->and($approved->override_approved_by)->toBe($approver->id)
        ->and($approved->availableKobo())->toBe(20_000);
});

it('excludes cancelled credits from source capacity and rejects duplicate or foreign lines', function () {
    $maker = proc07Admin();
    $approver = proc07Admin();
    $supplier = Supplier::factory()->create(['status' => 'active']);
    $invoice = proc07Invoice($supplier, $maker);
    $otherInvoice = proc07Invoice(Supplier::factory()->create(['status' => 'active']), $maker);
    $service = app(SupplierCreditService::class);
    $cancelled = $service->create(proc07CreditPayload($invoice), $maker);
    $service->cancel($cancelled, $maker, 'Duplicate document');
    $next = $service->create(proc07CreditPayload($invoice), $maker);
    $service->submit($next, $maker);
    $service->approve($next->fresh(), [], $approver);

    expect($next->fresh()->status)->toBe('approved');

    $foreignPayload = proc07CreditPayload($invoice);
    $foreignPayload['items'][0]['invoice_item_id'] = $otherInvoice->items()->sole()->id;

    expect(fn () => $service->create($foreignPayload, $maker))
        ->toThrow(InvalidProcurementStateException::class, 'selected source document');

    $duplicatePayload = proc07CreditPayload($invoice);
    $duplicatePayload['items'][] = $duplicatePayload['items'][0];

    expect(fn () => $service->create($duplicatePayload, $maker))
        ->toThrow(InvalidProcurementStateException::class, 'only once');
});

it('applies credit only to the named same-supplier payable and replays idempotently', function () {
    $maker = proc07Admin();
    $approver = proc07Admin();
    $supplier = Supplier::factory()->create(['status' => 'active']);
    $first = proc07Payable($maker, $approver, $supplier, 40_000);
    $selected = proc07Payable($maker, $approver, $supplier, 40_000);
    $foreign = proc07Payable($maker, $approver, Supplier::factory()->create(), 60_000);
    $credit = proc07ApprovedCredit($maker, $approver, $supplier);
    $service = app(SupplierCreditService::class);
    $payload = [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_payable_id' => $selected->id,
        'amount' => '400.0000',
    ];

    expect(fn () => $service->apply($credit, [...$payload, 'supplier_payable_id' => $foreign->id], $approver))
        ->toThrow(InvalidProcurementStateException::class, 'same supplier');

    $application = $service->apply($credit, $payload, $approver);
    $replay = $service->apply($credit->fresh(), $payload, $approver);
    $journal = JournalEntry::where('idempotency_key', 'supplier.credit.applied:'.$application->id)->sole();

    expect($replay->id)->toBe($application->id)
        ->and(SupplierCreditApplication::count())->toBe(1)
        ->and($first->fresh()->outstandingKobo())->toBe(40_000)
        ->and($selected->fresh()->outstandingKobo())->toBe(0)
        ->and($selected->fresh()->status)->toBe('settled')
        ->and($credit->fresh()->availableKobo())->toBe(20_000)
        ->and($credit->fresh()->status)->toBe('partially_applied')
        ->and(proc07Line($journal, '2000')->type)->toBe('debit')
        ->and(proc07Line($journal, '1500')->type)->toBe('credit')
        ->and(proc07Line($journal, '1000'))->toBeNull()
        ->and($service->reconcileSupplier($supplier->id)['difference_kobo'])->toBe(0);

    expect(fn () => $service->apply($credit->fresh(), [...$payload, 'amount' => '400.0100'], $approver))
        ->toThrow(IdempotencyConflictException::class);
});

it('caps refunds at the unapplied balance and reconciles advances with credits', function () {
    $maker = proc07Admin();
    $approver = proc07Admin();
    $supplier = Supplier::factory()->create(['status' => 'active']);
    $payable = proc07Payable($maker, $approver, $supplier);
    $credit = proc07ApprovedCredit($maker, $approver, $supplier);
    $advanceService = app(SupplierAdvanceService::class);
    $advance = $advanceService->create([
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'account_id' => Account::where('code', '1000')->sole()->id,
        'amount' => '100.0000',
        'payment_date' => today()->toDateString(),
        'description' => 'Prepayment',
    ], $maker);
    $advanceService->submit($advance, $maker);
    $advanceService->approve($advance->fresh(), $approver);
    $service = app(SupplierCreditService::class);
    $service->apply($credit, [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_payable_id' => $payable->id,
        'amount' => '400.0000',
    ], $approver);
    $payload = [
        'idempotency_key' => (string) Str::uuid(),
        'account_id' => Account::where('code', '1000')->sole()->id,
        'amount' => '100.0000',
        'reason' => 'Unused credit refunded',
    ];
    $refund = $service->refund($credit, $payload, $approver);
    $replay = $service->refund($credit->fresh(), $payload, $approver);
    $journal = JournalEntry::where('idempotency_key', 'supplier.credit.refunded:'.$refund->id)->sole();

    expect($replay->id)->toBe($refund->id)
        ->and($credit->fresh()->availableKobo())->toBe(10_000)
        ->and($credit->fresh()->status)->toBe('partially_refunded')
        ->and(proc07Line($journal, '1000')->type)->toBe('debit')
        ->and(proc07Line($journal, '1500')->type)->toBe('credit')
        ->and($advanceService->reconcileSupplier($supplier->id)['difference_kobo'])->toBe(0)
        ->and($service->reconcileSupplier($supplier->id))->toBe([
            'register_kobo' => 20_000,
            'ledger_kobo' => 20_000,
            'difference_kobo' => 0,
        ]);

    expect(fn () => $service->refund($credit->fresh(), [...$payload, 'idempotency_key' => (string) Str::uuid(), 'amount' => '100.0100'], $approver))
        ->toThrow(InvalidProcurementStateException::class, 'unapplied supplier credit balance');

    $service->refund($credit->fresh(), [...$payload, 'idempotency_key' => (string) Str::uuid(), 'amount' => '100.0000'], $approver);

    expect($credit->fresh()->availableKobo())->toBe(0)
        ->and($credit->fresh()->status)->toBe('refunded')
        ->and($service->reconcileSupplier($supplier->id)['difference_kobo'])->toBe(0);
});

it('reverses only fully unused credits through a different administrator', function () {
    $maker = proc07Admin();
    $approver = proc07Admin();
    $reverser = proc07Admin();
    $supplier = Supplier::factory()->create(['status' => 'active']);
    $credit = proc07ApprovedCredit($maker, $approver, $supplier);
    $service = app(SupplierCreditService::class);

    expect(fn () => $service->reverse($credit, ['reason' => 'Credit issued in error'], $approver))
        ->toThrow(InvalidProcurementStateException::class, 'preparer or approver');

    $reversed = $service->reverse($credit, ['reason' => 'Credit issued in error'], $reverser);
    $original = JournalEntry::where('idempotency_key', 'supplier.credit.approved:'.$credit->id)->sole();
    $reversal = JournalEntry::where('idempotency_key', 'reversal:'.$original->id)->sole();

    expect($reversed->status)->toBe('reversed')
        ->and($reversed->availableKobo())->toBe(0)
        ->and($original->fresh()->status)->toBe('reversed')
        ->and(proc07Line($reversal, '1500')->type)->toBe('credit')
        ->and($service->reconcileSupplier($supplier->id)['difference_kobo'])->toBe(0);

    $used = proc07ApprovedCredit($maker, $approver, $supplier);
    $payable = proc07Payable($maker, $approver, $supplier);
    $service->apply($used, [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_payable_id' => $payable->id,
        'amount' => '100.0000',
    ], $approver);

    expect(fn () => $service->reverse($used->fresh(), ['reason' => 'Too late'], $reverser))
        ->toThrow(InvalidProcurementStateException::class, 'fully unused');
});

it('gates every route by its exact capability and renders credit pages', function () {
    $viewer = proc07Admin(['accounting.supplier-credits.view']);
    $manager = proc07Admin(['accounting.supplier-credits.manage']);
    $approver = proc07Admin(['accounting.supplier-credits.view', 'accounting.supplier-credits.approve']);
    $applier = proc07Admin(['accounting.supplier-credits.view', 'accounting.supplier-credits.apply']);
    $supplier = Supplier::factory()->create(['status' => 'active']);
    $invoice = proc07Invoice($supplier, $manager);
    $service = app(SupplierCreditService::class);
    $credit = $service->create(proc07CreditPayload($invoice), $manager);
    $service->submit($credit, $manager);
    $payable = proc07Payable(proc07Admin(), proc07Admin(), $supplier);

    $this->actingAs($viewer, 'admin')
        ->get(route('admin.accounting.supplier-credits.index'))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->component('admin/accounting/supplier-credits/index'));
    $this->actingAs($viewer, 'admin')
        ->get(route('admin.accounting.supplier-credits.show', $credit))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->component('admin/accounting/supplier-credits/show'));
    $this->actingAs($viewer, 'admin')
        ->get(route('admin.accounting.supplier-credits.create'))
        ->assertForbidden();
    $this->actingAs($manager, 'admin')
        ->get(route('admin.accounting.supplier-credits.index'))
        ->assertForbidden();
    $this->actingAs($manager, 'admin')
        ->post(route('admin.accounting.supplier-credits.approve', $credit))
        ->assertForbidden();
    $this->actingAs($approver, 'admin')
        ->post(route('admin.accounting.supplier-credits.approve', $credit))
        ->assertRedirect(route('admin.accounting.supplier-credits.show', $credit))
        ->assertSessionHasNoErrors();
    $this->actingAs($approver, 'admin')
        ->post(route('admin.accounting.supplier-credits.apply', $credit), [
            'idempotency_key' => (string) Str::uuid(),
            'supplier_payable_id' => $payable->id,
            'amount' => '100.0000',
        ])
        ->assertForbidden();
    $this->actingAs($applier, 'admin')
        ->post(route('admin.accounting.supplier-credits.refund', $credit), [
            'idempotency_key' => (string) Str::uuid(),
            'account_id' => Account::where('code', '1000')->sole()->id,
            'amount' => '100.0000',
            'reason' => 'Unused balance refunded',
        ])
        ->assertRedirect(route('admin.accounting.supplier-credits.show', $credit))
        ->assertSessionHasNoErrors();

    expect($credit->fresh()->availableKobo())->toBe(50_000);
});

it('validates credit input and protects append-only records', function () {
    $manager = proc07Admin(['accounting.supplier-credits.manage']);
    $maker = proc07Admin();
    $approver = proc07Admin();
    $supplier = Supplier::factory()->create(['status' => 'active']);
    $invoice = proc07Invoice($supplier, $maker);
    $payload = proc07CreditPayload($invoice);

    $this->actingAs($manager, 'admin')
        ->post(route('admin.accounting.supplier-credits.store'), [...$payload, 'items' => [[...$payload['items'][0], 'unit_amount' => '0.0000']]])
        ->assertSessionHasErrors('items.0.unit_amount');
    $this->actingAs($manager, 'admin')
        ->post(route('admin.accounting.supplier-credits.store'), [...$payload, 'type' => 'return', 'items' => [$payload['items'][0]]])
        ->assertSessionHasErrors(['items.0.goods_received_note_item_id', 'items.0.invoice_item_id', 'source_id']);

    $credit = proc07ApprovedCredit($maker, $approver, $supplier);
    $payable = proc07Payable($maker, $approver, $supplier);
    $application = app(SupplierCreditService::class)->apply($credit, [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_payable_id' => $payable->id,
        'amount' => '100.0000',
    ], $approver);
    $transaction = $credit->transactions()->where('type', 'approval')->sole();

    expect(fn () => $transaction->update(['amount' => '1.0000']))
        ->toThrow(InvalidProcurementStateException::class, 'append-only')
        ->and(fn () => $transaction->delete())->toThrow(InvalidProcurementStateException::class, 'cannot be deleted')
        ->and(fn () => $application->update(['amount' => '1.0000']))
        ->toThrow(InvalidProcurementStateException::class, 'append-only')
        ->and(fn () => $application->delete())->toThrow(InvalidProcurementStateException::class, 'cannot be deleted');
});
