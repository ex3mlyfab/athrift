<?php

use App\Accounting\JournalLine;
use App\Accounting\LedgerService;
use App\Models\Account;
use App\Models\AccountMapping;
use App\Models\GoodsReceivedNote;
use App\Models\InventoryTransaction;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\PaymentVoucher;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierPayable;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\PettyCashService;
use App\Services\SupplierPayableService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
    Gate::before(fn () => true);
});

function acc08Admin(): User
{
    return User::factory()->admin()->create();
}

function acc08Line(JournalEntry $journal, string $code): ?LedgerLine
{
    $accountId = Account::where('code', $code)->value('id');

    return $journal->lines->firstWhere('account_id', $accountId);
}

/**
 * @return array<string, mixed>
 */
function acc08DirectBillPayload(Supplier $supplier, string $amount = '4500.0000'): array
{
    return [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'supplier_invoice_number' => 'ACC-08-'.Str::upper(Str::random(8)),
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

/**
 * @return array<string, mixed>
 */
function acc08NonPoGrnPayload(Supplier $supplier, Store $store, Product $recoverableProduct, Product $nonrecoverableProduct): array
{
    return [
        'supplier_id' => $supplier->id,
        'store_id' => $store->id,
        'received_date' => today()->toDateString(),
        'payment_terms_days' => 14,
        'freight_amount' => '10.0000',
        'additional_nonrecoverable_tax_amount' => '4.0000',
        'items' => [
            [
                'product_id' => $recoverableProduct->id,
                'accepted_quantity' => 2,
                'unit_cost' => '100.0000',
                'tax_rate' => '7.5000',
                'tax_recoverable' => true,
            ],
            [
                'product_id' => $nonrecoverableProduct->id,
                'accepted_quantity' => 1,
                'unit_cost' => '80.0000',
                'tax_rate' => '7.5000',
                'tax_recoverable' => false,
            ],
        ],
    ];
}

it('keeps a received bill as a draft until approval and then posts supplier payables', function () {
    $maker = acc08Admin();
    $approver = acc08Admin();
    $supplier = Supplier::create(['name' => 'Accommodation Vendor']);
    $payload = acc08DirectBillPayload($supplier);

    $this->actingAs($maker, 'admin')
        ->post(route('admin.accounting.bills.store'), $payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.accounting.bills.show', Invoice::sole()));

    $bill = Invoice::sole();

    expect($bill->status)->toBe('draft')
        ->and($bill->purpose)->toBe('expense.software')
        ->and(JournalEntry::count())->toBe(0)
        ->and(SupplierPayable::count())->toBe(0);

    $this->actingAs($maker, 'admin')->post(route('admin.accounting.bills.submit', $bill))->assertRedirect();
    $this->actingAs($approver, 'admin')->post(route('admin.accounting.bills.approve', $bill))->assertRedirect();
    $this->actingAs($maker, 'admin')->post(route('admin.accounting.bills.post', $bill))->assertRedirect();

    $journal = JournalEntry::where('idempotency_key', 'supplier.bill.posted:'.$bill->id)->sole();
    $payable = SupplierPayable::where('source_id', $bill->id)->sole();

    expect($bill->fresh()->status)->toBe('posted')
        ->and(acc08Line($journal, '5500')->type)->toBe('debit')
        ->and((string) acc08Line($journal, '5500')->amount)->toBe('4500.0000')
        ->and(acc08Line($journal, '2000')->type)->toBe('credit')
        ->and($payable->document_number)->toBe($bill->supplier_invoice_number)
        ->and($payable->outstandingKobo())->toBe(450_000);
});

it('does not double post a received bill', function () {
    $bill = Invoice::factory()->create([
        'reference' => 'BILL-08',
        'amount' => 1000,
        'subtotal' => '1000.0000',
        'landed_cost_total' => '1000.0000',
        'status' => 'sent',
    ]);

    $service = app(AccountingService::class);
    $service->recordBillReceived($bill);
    $service->recordBillReceived($bill);

    expect(JournalEntry::where('idempotency_key', 'supplier.bill.posted:'.$bill->id)->count())->toBe(1);
});

it('rolls back an approved bill when its purpose is not mapped at posting', function () {
    $maker = acc08Admin();
    $approver = acc08Admin();
    $supplier = Supplier::create(['name' => 'Vendor']);
    $payload = acc08DirectBillPayload($supplier, '900.0000');
    AccountMapping::where('purpose', 'expense.software')->delete();

    $this->actingAs($maker, 'admin')->post(route('admin.accounting.bills.store'), $payload)->assertSessionHasNoErrors();
    $bill = Invoice::sole();
    $this->actingAs($maker, 'admin')->post(route('admin.accounting.bills.submit', $bill))->assertSessionHasNoErrors();
    $this->actingAs($approver, 'admin')->post(route('admin.accounting.bills.approve', $bill))->assertSessionHasNoErrors();
    $this->actingAs($maker, 'admin')->post(route('admin.accounting.bills.post', $bill))->assertSessionHasErrors('error');

    expect($bill->fresh()->status)->toBe('approved')
        ->and(Invoice::count())->toBe(1)
        ->and(JournalEntry::count())->toBe(0)
        ->and(SupplierPayable::count())->toBe(0);
});

it('posts a supplier payment voucher against payables', function () {
    $admin = acc08Admin();
    $cash = Account::where('code', '1000')->firstOrFail();

    $voucher = PaymentVoucher::create([
        'voucher_number' => 'PV-08-1',
        'supplier_id' => Supplier::create(['name' => 'Vendor'])->id,
        'account_id' => $cash->id,
        'amount' => 5000,
        'currency' => 'NGN',
        'description' => 'Settle invoice',
        'status' => 'paid',
        'prepared_by' => $admin->id,
        'paid_at' => now(),
    ]);

    app(AccountingService::class)->recordPaymentVoucher($voucher);

    $journal = JournalEntry::where('idempotency_key', 'supplier.payment:'.$voucher->id)->firstOrFail();

    expect(acc08Line($journal, '2000')->type)->toBe('debit')
        ->and(acc08Line($journal, '1000')->type)->toBe('credit')
        ->and((string) acc08Line($journal, '1000')->amount)->toBe('5000.0000');
});

it('posts an expense voucher directly to the chosen expense purpose', function () {
    $admin = acc08Admin();
    $petty = Account::where('code', '1100')->firstOrFail();

    $this->actingAs($admin, 'admin')->post('/admin/accounting/vouchers', [
        'idempotency_key' => (string) Str::uuid(),
        'expense_purpose' => 'expense.bank_charges',
        'account_id' => $petty->id,
        'amount' => '300.0000',
        'description' => 'Monthly maintenance fee',
    ])->assertRedirect(route('admin.accounting.vouchers.index'));

    $voucher = PaymentVoucher::sole();
    $journal = JournalEntry::where('idempotency_key', 'voucher.expense:'.$voucher->id)->firstOrFail();

    expect($voucher->expense_purpose)->toBe('expense.bank_charges')
        ->and(acc08Line($journal, '5100')->type)->toBe('debit')
        ->and(acc08Line($journal, '1100')->type)->toBe('credit');
});

it('posts petty cash funding and expenses', function () {
    $service = app(PettyCashService::class);

    $service->fund(2000, 'Float top-up');
    $service->spend(700, 'expense.admin', 'Stationery');

    $funding = JournalEntry::where('idempotency_key', 'like', 'petty_cash.funding:%')->sole();
    $expense = JournalEntry::where('idempotency_key', 'like', 'petty_cash.expense:%')->sole();

    expect(acc08Line($funding, '1100')->type)->toBe('debit')
        ->and(acc08Line($funding, '1000')->type)->toBe('credit')
        ->and(acc08Line($expense, '5000')->type)->toBe('debit')
        ->and(acc08Line($expense, '1100')->type)->toBe('credit')
        ->and((string) acc08Line($expense, '1100')->amount)->toBe('700.0000');
});

it('rejects an unsupported petty cash purpose', function () {
    expect(fn () => app(PettyCashService::class)->spend(100, 'expense.cogs'))
        ->toThrow(InvalidArgumentException::class);
});

it('posts a confirmed non PO GRN exactly and enforces super admin maker checker separation', function () {
    $this->seed(RbacSeeder::class);

    $receiver = User::query()
        ->whereHas('roles', fn ($query) => $query->where('name', 'super_admin'))
        ->firstOrFail();
    $receiver->load('roles.permissions');
    $confirmer = acc08Admin();
    $supplier = Supplier::factory()->create(['payment_terms_days' => 14]);
    $store = Store::create(['name' => 'PROC-04 Posting Store', 'is_active' => true]);
    $recoverableProduct = Product::factory()->create(['type' => 'goods', 'is_inventory_tracked' => true]);
    $nonrecoverableProduct = Product::factory()->create(['type' => 'goods', 'is_inventory_tracked' => true]);
    $payload = acc08NonPoGrnPayload($supplier, $store, $recoverableProduct, $nonrecoverableProduct);

    $this->actingAs($receiver, 'admin')
        ->post(route('admin.commerce.grn.store'), $payload)
        ->assertRedirect(route('admin.commerce.grn.index'))
        ->assertSessionHasNoErrors();

    $grn = GoodsReceivedNote::sole();

    expect($grn->status)->toBe('draft')
        ->and($grn->purchase_order_id)->toBeNull()
        ->and(ProductBatch::count())->toBe(0)
        ->and(InventoryTransaction::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0)
        ->and(SupplierPayable::count())->toBe(0);

    $this->actingAs($receiver, 'admin')
        ->post(route('admin.commerce.grn.confirm', $grn))
        ->assertSessionHasErrors('error');

    expect($grn->fresh()->status)->toBe('draft')
        ->and($grn->fresh()->confirmed_by_id)->toBeNull()
        ->and(ProductBatch::count())->toBe(0)
        ->and(InventoryTransaction::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0)
        ->and(SupplierPayable::count())->toBe(0);

    $this->actingAs($confirmer, 'admin')
        ->post(route('admin.commerce.grn.confirm', $grn))
        ->assertRedirect();

    $grn->refresh();
    $journal = JournalEntry::where('idempotency_key', 'grn.received:'.$grn->id)->sole();
    $payable = SupplierPayable::where('source_type', $grn->getMorphClass())->where('source_id', $grn->id)->sole();
    $batches = ProductBatch::query()->get()->keyBy('product_id');
    $ledger = app(LedgerService::class);

    expect($grn->status)->toBe('confirmed')
        ->and($grn->confirmed_by_id)->toBe($confirmer->id)
        ->and($grn->subtotal)->toBe('280.0000')
        ->and($grn->tax_total)->toBe('15.0000')
        ->and($grn->nonrecoverable_tax_amount)->toBe('10.0000')
        ->and($grn->freight_amount)->toBe('10.0000')
        ->and($grn->landed_cost_total)->toBe('300.0000')
        ->and($grn->total)->toBe('315.0000')
        ->and($journal->lines)->toHaveCount(3)
        ->and(acc08Line($journal, '1400')->type)->toBe('debit')
        ->and(JournalLine::toKobo((string) acc08Line($journal, '1400')->amount))->toBe(30_000)
        ->and(acc08Line($journal, '1150')->type)->toBe('debit')
        ->and(JournalLine::toKobo((string) acc08Line($journal, '1150')->amount))->toBe(1_500)
        ->and(acc08Line($journal, '2000')->type)->toBe('credit')
        ->and(JournalLine::toKobo((string) acc08Line($journal, '2000')->amount))->toBe(31_500)
        ->and($journal->lines->pluck('supplier_id')->unique()->all())->toBe([$supplier->id])
        ->and($payable->supplier_id)->toBe($supplier->id)
        ->and($payable->journal_entry_id)->toBe($journal->id)
        ->and($payable->original_amount)->toBe('315.0000')
        ->and($payable->recognized_amount)->toBe('315.0000')
        ->and($payable->outstanding_amount)->toBe('315.0000')
        ->and($payable->status)->toBe('open')
        ->and($payable->due_date->toDateString())->toBe(today()->addDays(14)->toDateString())
        ->and($batches)->toHaveCount(2)
        ->and($batches[$recoverableProduct->id]->quantity_current)->toBe(2)
        ->and($batches[$recoverableProduct->id]->currentValueKobo())->toBe(21_000)
        ->and($batches[$nonrecoverableProduct->id]->quantity_current)->toBe(1)
        ->and($batches[$nonrecoverableProduct->id]->currentValueKobo())->toBe(9_000)
        ->and(InventoryTransaction::where('type', 'IN')->count())->toBe(2)
        ->and(InventoryTransaction::where('type', 'OUT')->count())->toBe(0)
        ->and(JournalLine::toKobo($ledger->balance('inventory')))->toBe(30_000)
        ->and(JournalLine::toKobo($ledger->balance('tax.input_vat')))->toBe(1_500)
        ->and($ledger->supplierBalanceKobo($supplier->id, 'payable.suppliers'))->toBe(31_500)
        ->and(app(SupplierPayableService::class)->reconcileSupplier($supplier->id)['difference_kobo'])->toBe(0);
});

it('reverses an untouched non PO GRN with exact mirror entries and clears stock and payable', function () {
    $receiver = acc08Admin();
    $confirmer = acc08Admin();
    $reverser = acc08Admin();
    $supplier = Supplier::factory()->create(['payment_terms_days' => 14]);
    $store = Store::create(['name' => 'PROC-04 Reversal Store', 'is_active' => true]);
    $recoverableProduct = Product::factory()->create(['type' => 'goods', 'is_inventory_tracked' => true]);
    $nonrecoverableProduct = Product::factory()->create(['type' => 'goods', 'is_inventory_tracked' => true]);
    $payload = acc08NonPoGrnPayload($supplier, $store, $recoverableProduct, $nonrecoverableProduct);

    $this->actingAs($receiver, 'admin')
        ->post(route('admin.commerce.grn.store'), $payload)
        ->assertRedirect(route('admin.commerce.grn.index'))
        ->assertSessionHasNoErrors();

    $grn = GoodsReceivedNote::sole();

    $this->actingAs($confirmer, 'admin')
        ->post(route('admin.commerce.grn.confirm', $grn))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $originalJournal = JournalEntry::where('idempotency_key', 'grn.received:'.$grn->id)->sole();
    $payable = SupplierPayable::where('source_type', $grn->getMorphClass())->where('source_id', $grn->id)->sole();

    $this->actingAs($reverser, 'admin')
        ->post(route('admin.commerce.grn.reverse', $grn), ['reason' => 'Supplier rejected the delivery'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $reversed = $grn->fresh();
    $reversal = JournalEntry::whereKey($reversed->reversal_journal_entry_id)->sole();
    $payable->refresh();
    $adjustment = $payable->adjustments()->sole();
    $ledger = app(LedgerService::class);

    expect($reversed->status)->toBe('reversed')
        ->and($reversed->reversed_by_id)->toBe($reverser->id)
        ->and($reversed->journal_entry_id)->toBe($originalJournal->id)
        ->and($originalJournal->fresh()->status)->toBe('reversed')
        ->and($reversal->reversal_of_id)->toBe($originalJournal->id)
        ->and($reversal->idempotency_key)->toBe('reversal:'.$originalJournal->id)
        ->and($reversal->lines)->toHaveCount(3)
        ->and(acc08Line($reversal, '1400')->type)->toBe('credit')
        ->and(JournalLine::toKobo((string) acc08Line($reversal, '1400')->amount))->toBe(30_000)
        ->and(acc08Line($reversal, '1150')->type)->toBe('credit')
        ->and(JournalLine::toKobo((string) acc08Line($reversal, '1150')->amount))->toBe(1_500)
        ->and(acc08Line($reversal, '2000')->type)->toBe('debit')
        ->and(JournalLine::toKobo((string) acc08Line($reversal, '2000')->amount))->toBe(31_500)
        ->and($reversal->lines->pluck('supplier_id')->unique()->all())->toBe([$supplier->id])
        ->and(JournalEntry::count())->toBe(2)
        ->and(ProductBatch::count())->toBe(2)
        ->and((int) ProductBatch::sum('quantity_current'))->toBe(0)
        ->and(ProductBatch::where('status', 'depleted')->count())->toBe(2)
        ->and(InventoryTransaction::where('type', 'IN')->count())->toBe(2)
        ->and(InventoryTransaction::where('type', 'OUT')->count())->toBe(2)
        ->and((int) InventoryTransaction::where('type', 'OUT')->sum('quantity'))->toBe(3)
        ->and($payable->status)->toBe('cancelled')
        ->and($payable->outstandingKobo())->toBe(0)
        ->and($payable->recognizedKobo())->toBe(31_500)
        ->and($payable->settledKobo())->toBe(0)
        ->and($adjustment->type)->toBe('grn_reversal')
        ->and($adjustment->direction)->toBe('debit')
        ->and($adjustment->amountKobo())->toBe(31_500)
        ->and($adjustment->journal_entry_id)->toBe($reversal->id)
        ->and(JournalLine::toKobo($ledger->balance('inventory')))->toBe(0)
        ->and(JournalLine::toKobo($ledger->balance('tax.input_vat')))->toBe(0)
        ->and($ledger->supplierBalanceKobo($supplier->id, 'payable.suppliers'))->toBe(0)
        ->and(app(SupplierPayableService::class)->outstandingKobo($supplier->id))->toBe(0)
        ->and(app(SupplierPayableService::class)->reconcileSupplier($supplier->id)['difference_kobo'])->toBe(0);
});

it('rolls back non PO GRN inventory when journal posting fails', function () {
    $receiver = acc08Admin();
    $confirmer = acc08Admin();
    $supplier = Supplier::factory()->create(['payment_terms_days' => 14]);
    $store = Store::create(['name' => 'PROC-04 Atomic Store', 'is_active' => true]);
    $recoverableProduct = Product::factory()->create(['type' => 'goods', 'is_inventory_tracked' => true]);
    $nonrecoverableProduct = Product::factory()->create(['type' => 'goods', 'is_inventory_tracked' => true]);
    $payload = acc08NonPoGrnPayload($supplier, $store, $recoverableProduct, $nonrecoverableProduct);

    $this->actingAs($receiver, 'admin')
        ->post(route('admin.commerce.grn.store'), $payload)
        ->assertRedirect(route('admin.commerce.grn.index'))
        ->assertSessionHasNoErrors();

    $grn = GoodsReceivedNote::sole();
    AccountMapping::where('purpose', 'tax.input_vat')->delete();

    $this->actingAs($confirmer, 'admin')
        ->post(route('admin.commerce.grn.confirm', $grn))
        ->assertSessionHasErrors('error');

    expect($grn->fresh()->status)->toBe('draft')
        ->and($grn->fresh()->confirmed_by_id)->toBeNull()
        ->and($grn->fresh()->journal_entry_id)->toBeNull()
        ->and($grn->items()->count())->toBe(2)
        ->and(ProductBatch::count())->toBe(0)
        ->and(InventoryTransaction::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0)
        ->and(SupplierPayable::count())->toBe(0);
});
