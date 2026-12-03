<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Accounting\Exceptions\ClosedPeriodException;
use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\ApplySupplierCreditRequest;
use App\Http\Requests\Admin\Accounting\ApproveSupplierCreditRequest;
use App\Http\Requests\Admin\Accounting\CancelSupplierCreditRequest;
use App\Http\Requests\Admin\Accounting\RefundSupplierCreditRequest;
use App\Http\Requests\Admin\Accounting\ReverseSupplierCreditRequest;
use App\Http\Requests\Admin\Accounting\StoreSupplierCreditRequest;
use App\Http\Requests\Admin\Accounting\SubmitSupplierCreditRequest;
use App\Models\Account;
use App\Models\AccountMapping;
use App\Models\ActivityLog;
use App\Models\GoodsReceivedNote;
use App\Models\GoodsReceivedNoteItem;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Supplier;
use App\Models\SupplierCredit;
use App\Models\SupplierCreditApplication;
use App\Models\SupplierCreditItem;
use App\Models\SupplierCreditTransaction;
use App\Models\SupplierPayable;
use App\Models\User;
use App\Services\SupplierCreditService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SupplierCreditController extends Controller
{
    public function index(Request $request): Response
    {
        $query = SupplierCredit::query()
            ->with('supplier:id,name')
            ->latest('created_at');

        $query
            ->when($request->filled('supplier_id'), fn (Builder $query): Builder => $query->where('supplier_id', $request->string('supplier_id')))
            ->when($request->filled('status'), fn (Builder $query): Builder => $query->where('status', $request->string('status')))
            ->when($request->filled('search'), function (Builder $query) use ($request): Builder {
                $search = '%'.$request->string('search')->trim().'%';

                return $query->where(function (Builder $query) use ($search): Builder {
                    return $query
                        ->where('credit_number', 'like', $search)
                        ->orWhere('supplier_credit_number', 'like', $search)
                        ->orWhereHas('supplier', fn (Builder $supplier): Builder => $supplier->where('name', 'like', $search));
                });
            });

        return Inertia::render('admin/accounting/supplier-credits/index', [
            'credits' => $query->paginate(20)->through(fn (SupplierCredit $credit): array => [
                ...$this->creditPayload($credit),
                'available' => $credit->availableKobo() / 100,
            ])->withQueryString(),
            'suppliers' => Supplier::query()->select(['id', 'name'])->orderBy('name')->get(),
            'filters' => [
                'supplier_id' => $request->string('supplier_id')->toString(),
                'status' => $request->string('status')->toString(),
                'search' => $request->string('search')->toString(),
            ],
            'canManage' => $this->can('accounting.supplier-credits.manage'),
            'canApprove' => $this->can('accounting.supplier-credits.approve'),
            'canApply' => $this->can('accounting.supplier-credits.apply'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/accounting/supplier-credits/create', [
            ...$this->formOptions(),
            'today' => today()->toDateString(),
        ]);
    }

    public function store(StoreSupplierCreditRequest $request, SupplierCreditService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->create($request->validated(), $this->actor($request)),
            'The supplier credit could not be created.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.supplier-credits.show', $result)
            ->with('success', 'Supplier credit saved as a draft. No stock or ledger movement was recorded.');
    }

    public function show(Request $request, SupplierCredit $credit, SupplierCreditService $service): Response
    {
        $credit->load([
            'supplier:id,code,name',
            'preparer:id,first_name,last_name',
            'approver:id,first_name,last_name',
            'reverser:id,first_name,last_name',
            'items.batch:id,goods_received_note_item_id,batch_number',
            'applications.payable:id,document_number',
            'transactions.application.payable:id,document_number',
            'transactions.account:id,code,name',
            'transactions.journalEntry:id,reference,status',
            'transactions.creator:id,first_name,last_name',
        ]);
        $payables = SupplierPayable::query()
            ->where('supplier_id', $credit->supplier_id)
            ->open()
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(fn (SupplierPayable $payable): array => [
                'id' => $payable->id,
                'document_number' => $payable->document_number,
                'document_type' => $payable->document_type,
                'due_date' => $payable->due_date->toDateString(),
                'outstanding' => $payable->outstandingKobo() / 100,
            ]);
        $activities = ActivityLog::query()
            ->forSubject(SupplierCredit::class, $credit->id)
            ->with('actor:id,first_name,last_name')
            ->latest('occurred_at')
            ->limit(30)
            ->get();

        return Inertia::render('admin/accounting/supplier-credits/show', [
            'credit' => [
                ...$this->creditPayload($credit),
                'available' => $credit->availableKobo() / 100,
                'source_snapshot' => $credit->source_snapshot,
                'prepared_by' => $credit->preparer?->only(['id', 'first_name', 'last_name']),
                'submitted_by' => $credit->submitted_by,
                'approved_by' => $credit->approver?->only(['id', 'first_name', 'last_name']),
                'reversed_by' => $credit->reverser?->only(['id', 'first_name', 'last_name']),
                'submitted_at' => $credit->submitted_at?->toIso8601String(),
                'approved_at' => $credit->approved_at?->toIso8601String(),
                'reversed_at' => $credit->reversed_at?->toIso8601String(),
                'override_reason' => $credit->override_reason,
                'cancellation_reason' => $credit->cancellation_reason,
                'reversal_reason' => $credit->reversal_reason,
                'journal_entry_id' => $credit->journal_entry_id,
                'reversal_journal_entry_id' => $credit->reversal_journal_entry_id,
            ],
            'items' => $credit->items->map(fn (SupplierCreditItem $item): array => [
                'id' => $item->id,
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit_amount' => $item->unitAmountKobo() / 100,
                'subtotal' => $item->subtotalKobo() / 100,
                'vat_amount' => $item->vatKobo() / 100,
                'inventory_amount' => $item->inventoryKobo() / 100,
                'variance_amount' => $item->varianceKobo() / 100,
                'amount' => $item->amountKobo() / 100,
                'batch_number' => $item->batch?->batch_number,
            ])->values(),
            'transactions' => $credit->transactions->sortByDesc('created_at')->values()->map(fn (SupplierCreditTransaction $transaction): array => [
                'id' => $transaction->id,
                'type' => $transaction->type,
                'direction' => $transaction->direction,
                'amount' => $transaction->amountKobo() / 100,
                'balance_after' => $transaction->balanceAfterKobo() / 100,
                'reason' => $transaction->reason,
                'created_at' => $transaction->created_at->toIso8601String(),
                'created_by' => $transaction->creator?->only(['first_name', 'last_name']),
                'application_number' => $transaction->application?->application_number,
                'document_number' => $transaction->application?->payable?->document_number,
                'account' => $transaction->account?->only(['code', 'name']),
                'journal_entry_reference' => $transaction->journalEntry?->reference,
            ]),
            'payables' => $payables,
            'accounts' => $this->paymentAccounts(),
            'activities' => $activities,
            'authId' => $request->user('admin')?->id,
            'canManage' => $this->can('accounting.supplier-credits.manage'),
            'canApprove' => $this->can('accounting.supplier-credits.approve'),
            'canApply' => $this->can('accounting.supplier-credits.apply'),
            'reconciliation' => $service->reconcileSupplier($credit->supplier_id),
        ]);
    }

    public function submit(SubmitSupplierCreditRequest $request, SupplierCredit $credit, SupplierCreditService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->submit($credit, $this->actor($request)),
            'The supplier credit could not be submitted.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.supplier-credits.show', $credit)
            ->with('success', 'Supplier credit submitted for independent approval.');
    }

    public function approve(ApproveSupplierCreditRequest $request, SupplierCredit $credit, SupplierCreditService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->approve($credit, $request->validated(), $this->actor($request)),
            'The supplier credit could not be approved.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.supplier-credits.show', $credit)
            ->with('success', 'Supplier credit approved and posted. Any returned stock was removed from its original batch.');
    }

    public function cancel(CancelSupplierCreditRequest $request, SupplierCredit $credit, SupplierCreditService $service): RedirectResponse
    {
        $data = $request->validated();
        $result = $this->execute(
            fn () => $service->cancel($credit, $this->actor($request), $data['reason']),
            'The supplier credit could not be cancelled.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.supplier-credits.show', $credit)
            ->with('success', 'Supplier credit cancelled.');
    }

    public function reverse(ReverseSupplierCreditRequest $request, SupplierCredit $credit, SupplierCreditService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->reverse($credit, $request->validated(), $this->actor($request)),
            'The supplier credit could not be reversed.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.supplier-credits.show', $credit)
            ->with('success', 'Unused supplier credit reversed. Returned stock was restored to its original batch.');
    }

    public function apply(ApplySupplierCreditRequest $request, SupplierCredit $credit, SupplierCreditService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->apply($credit, $request->validated(), $this->actor($request)),
            'The supplier credit could not be applied.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.supplier-credits.show', $credit)
            ->with('success', 'Credit applied to the selected payable. No cash moved.');
    }

    public function refund(RefundSupplierCreditRequest $request, SupplierCredit $credit, SupplierCreditService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->refund($credit, $request->validated(), $this->actor($request)),
            'The supplier credit refund could not be recorded.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.supplier-credits.show', $credit)
            ->with('success', 'Supplier credit refund recorded.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        $invoices = Invoice::query()
            ->whereIn('status', ['posted', 'partially_paid', 'paid'])
            ->with(['supplier:id,name', 'items' => fn ($query) => $query->select(['id', 'invoice_id', 'description', 'quantity', 'unit_cost', 'tax_amount', 'total_amount'])])
            ->latest('issue_date')
            ->limit(100)
            ->get()
            ->map(fn (Invoice $invoice): array => [
                'id' => $invoice->id,
                'supplier_id' => $invoice->supplier_id,
                'supplier_name' => $invoice->supplier?->name,
                'reference' => $invoice->reference,
                'supplier_invoice_number' => $invoice->supplier_invoice_number,
                'status' => $invoice->status,
                'total' => $invoice->totalKobo() / 100,
                'items' => $invoice->items->map(fn (InvoiceItem $item): array => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'quantity' => (int) $item->quantity,
                    'unit_amount' => JournalLine::toKobo((string) $item->unit_cost) / 100,
                    'total' => $item->totalKobo() / 100,
                ])->values(),
            ]);
        $grns = GoodsReceivedNote::query()
            ->where('status', 'confirmed')
            ->with(['supplier:id,name', 'items' => fn ($query) => $query->select(['id', 'goods_received_note_id', 'product_snapshot', 'accepted_quantity', 'unit_cost', 'total_amount']), 'items.batch:id,goods_received_note_item_id,batch_number,quantity_current'])
            ->latest('received_date')
            ->limit(100)
            ->get()
            ->map(fn (GoodsReceivedNote $grn): array => [
                'id' => $grn->id,
                'supplier_id' => $grn->supplier_id,
                'supplier_name' => $grn->supplier->name,
                'reference' => $grn->grn_number,
                'status' => $grn->status,
                'total' => $grn->totalKobo() / 100,
                'items' => $grn->items->map(fn (GoodsReceivedNoteItem $item): array => [
                    'id' => $item->id,
                    'description' => $item->product_snapshot['name'] ?? 'Supplier return',
                    'quantity' => (int) $item->accepted_quantity,
                    'quantity_on_hand' => (int) $item->batch->quantity_current,
                    'unit_amount' => $item->accepted_quantity > 0 ? intdiv($item->totalKobo(), (int) $item->accepted_quantity) / 100 : 0,
                    'total' => $item->totalKobo() / 100,
                ])->values(),
            ]);

        return [
            'suppliers' => Supplier::query()->where('status', 'active')->select(['id', 'name'])->orderBy('name')->get(),
            'invoices' => $invoices,
            'grns' => $grns,
        ];
    }

    /** @return Collection<int, Account> */
    private function paymentAccounts(): Collection
    {
        $accountIds = AccountMapping::query()
            ->whereIn('purpose', (array) config('procurement.payment_account_purposes'))
            ->pluck('account_id');

        return Account::query()
            ->whereIn('id', $accountIds)
            ->where('is_active', true)
            ->where('is_postable', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    /**
     * @return array<string, mixed>
     */
    private function creditPayload(SupplierCredit $credit): array
    {
        return [
            'id' => $credit->id,
            'credit_number' => $credit->credit_number,
            'supplier_credit_number' => $credit->supplier_credit_number,
            'supplier_id' => $credit->supplier_id,
            'supplier' => $credit->supplier?->only(['id', 'name']),
            'source_type' => $credit->source_type,
            'source_id' => $credit->source_id,
            'type' => $credit->type,
            'credit_date' => $credit->credit_date->toDateString(),
            'amount' => $credit->amountKobo() / 100,
            'status' => $credit->status,
            'reason' => $credit->reason,
            'created_at' => $credit->created_at->toIso8601String(),
        ];
    }

    private function actor(Request $request): User
    {
        $actor = $request->user('admin');
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function execute(callable $operation, string $message): SupplierCredit|SupplierCreditApplication|SupplierCreditTransaction|RedirectResponse
    {
        try {
            return $operation();
        } catch (ClosedPeriodException|IdempotencyConflictException|InvalidProcurementStateException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()])->withInput();
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['error' => $message.' No financial changes were made.'])->withInput();
        }
    }

    private function can(string $permission): bool
    {
        return auth('admin')->user()?->can($permission) ?? false;
    }
}
