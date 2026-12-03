<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Accounting\Exceptions\ClosedPeriodException;
use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\ConfirmSupplierPaymentRequest;
use App\Http\Requests\Admin\Accounting\FailSupplierPaymentRequest;
use App\Http\Requests\Admin\Accounting\ReverseSupplierPaymentRequest;
use App\Http\Requests\Admin\Accounting\StoreSupplierPaymentRequest;
use App\Models\Account;
use App\Models\AccountMapping;
use App\Models\ActivityLog;
use App\Models\PaymentVoucher;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SupplierPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SupplierPaymentController extends Controller
{
    public function index(Request $request): Response
    {
        $query = PaymentVoucher::query()
            ->whereNotNull('supplier_id')
            ->whereNull('expense_purpose')
            ->with(['supplier:id,name', 'account:id,code,name'])
            ->latest();

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($payments) use ($search): void {
                $payments->where('voucher_number', 'like', '%'.$search.'%')
                    ->orWhereHas('supplier', fn ($suppliers) => $suppliers->where('name', 'like', '%'.$search.'%'));
            });
        }

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->input('supplier_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        return Inertia::render('admin/accounting/supplier-payments/index', [
            'payments' => $query->paginate(20)->withQueryString(),
            'suppliers' => Supplier::query()->whereIn('status', ['active', 'inactive'])->select(['id', 'name', 'default_wht_rate'])->orderBy('name')->get(),
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'supplier_id' => (string) $request->input('supplier_id', ''),
                'status' => (string) $request->input('status', ''),
            ],
            'canPrepare' => $request->user('admin')?->can('accounting.supplier-payments.prepare') ?? false,
        ]);
    }

    public function create(Request $request): Response
    {
        $supplierId = $request->input('supplier_id');
        $supplier = is_string($supplierId) ? Supplier::query()->find($supplierId) : null;
        $paymentAccountIds = AccountMapping::query()
            ->whereIn('purpose', (array) config('procurement.payment_account_purposes'))
            ->pluck('account_id');

        return Inertia::render('admin/accounting/supplier-payments/create', [
            'suppliers' => Supplier::query()->whereIn('status', ['active', 'inactive'])->select(['id', 'name', 'default_wht_rate'])->orderBy('name')->get(),
            'accounts' => Account::query()->whereIn('id', $paymentAccountIds)->where('is_active', true)->where('is_postable', true)->orderBy('name')->get(['id', 'code', 'name']),
            'payables' => $supplier === null ? [] : app(SupplierPaymentService::class)->openPayables($supplier->id)->map(fn ($payable): array => [
                'id' => $payable->id,
                'document_type' => $payable->document_type,
                'document_number' => $payable->document_number,
                'document_date' => $payable->document_date->toDateString(),
                'due_date' => $payable->due_date->toDateString(),
                'outstanding' => $payable->outstanding_amount,
            ])->values(),
            'selectedSupplierId' => $supplier->id ?? '',
            'defaultWhtRate' => $supplier->default_wht_rate ?? '0.0000',
        ]);
    }

    public function store(StoreSupplierPaymentRequest $request, SupplierPaymentService $service): RedirectResponse
    {
        $actor = $this->actor($request);

        try {
            $payment = $service->create($request->validated(), $actor);
        } catch (ClosedPeriodException|IdempotencyConflictException|InvalidProcurementStateException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()])->withInput();
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['error' => 'The supplier payment could not be prepared. No financial changes were made.'])->withInput();
        }

        return redirect()->route('admin.accounting.supplier-payments.show', $payment)
            ->with('success', 'Supplier payment prepared. Submit it for independent approval.');
    }

    public function show(Request $request, PaymentVoucher $payment): Response
    {
        $this->supplierPayment($payment);
        $payment->load([
            'supplier:id,name,tax_id',
            'account:id,code,name',
            'preparer:id,name',
            'submitter:id,name',
            'approver:id,name',
            'confirmer:id,name',
            'reverser:id,name',
            'journalEntry:id,reference',
            'reversalJournalEntry:id,reference',
            'paymentAllocations' => fn ($query) => $query->withSum('whtRemittanceItems', 'amount')->with(['supplierPayable:id,supplier_id,document_type,document_number,recognized_amount,settled_amount,outstanding_amount,status'])->orderBy('created_at')->orderBy('id'),
            'attempts' => fn ($query) => $query->with('creator:id,name')->orderBy('created_at')->orderBy('id'),
        ]);
        $activities = ActivityLog::query()
            ->where('subject_type', PaymentVoucher::class)
            ->where('subject_id', $payment->id)
            ->with('actor:id,name')
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();

        return Inertia::render('admin/accounting/supplier-payments/show', [
            ...$this->payload($request, $payment),
            'activities' => $activities,
        ]);
    }

    public function print(Request $request, PaymentVoucher $payment): Response
    {
        $this->supplierPayment($payment);
        $payment->load([
            'supplier:id,name,tax_id',
            'account:id,code,name',
            'preparer:id,name',
            'submitter:id,name',
            'approver:id,name',
            'confirmer:id,name',
            'reverser:id,name',
            'attempts',
            'paymentAllocations' => fn ($query) => $query->withSum('whtRemittanceItems', 'amount')->with('supplierPayable:id,document_type,document_number,outstanding_amount'),
        ]);

        return Inertia::render('admin/accounting/supplier-payments/print', $this->payload($request, $payment));
    }

    public function submit(Request $request, PaymentVoucher $payment, SupplierPaymentService $service): RedirectResponse
    {
        $this->supplierPayment($payment);

        try {
            $service->submit($payment, $this->actor($request));
        } catch (InvalidProcurementStateException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()]);
        }

        return back()->with('success', 'Supplier payment submitted for approval.');
    }

    public function approve(Request $request, PaymentVoucher $payment, SupplierPaymentService $service): RedirectResponse
    {
        $this->supplierPayment($payment);

        try {
            $service->approve($payment, $this->actor($request));
        } catch (InvalidProcurementStateException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()]);
        }

        return back()->with('success', 'Supplier payment approved. No cash has moved.');
    }

    public function confirm(ConfirmSupplierPaymentRequest $request, PaymentVoucher $payment, SupplierPaymentService $service): RedirectResponse
    {
        $this->supplierPayment($payment);

        try {
            $service->confirm($payment, $request->validated(), $this->actor($request));
        } catch (ClosedPeriodException|IdempotencyConflictException|InvalidProcurementStateException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()])->withInput();
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['error' => 'The supplier payment could not be confirmed. No financial changes were made.'])->withInput();
        }

        return back()->with('success', 'Supplier payment confirmed and posted.');
    }

    public function fail(FailSupplierPaymentRequest $request, PaymentVoucher $payment, SupplierPaymentService $service): RedirectResponse
    {
        $this->supplierPayment($payment);

        try {
            $service->fail($payment, $request->validated(), $this->actor($request));
        } catch (IdempotencyConflictException|InvalidProcurementStateException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()])->withInput();
        }

        return back()->with('success', 'Failed payment attempt recorded. No journal or payable movement was made.');
    }

    public function reverse(ReverseSupplierPaymentRequest $request, PaymentVoucher $payment, SupplierPaymentService $service): RedirectResponse
    {
        $this->supplierPayment($payment);

        try {
            $service->reverse($payment, $request->validated(), $this->actor($request));
        } catch (ClosedPeriodException|IdempotencyConflictException|InvalidProcurementStateException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()])->withInput();
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['error' => 'The supplier payment could not be reversed. No financial changes were made.'])->withInput();
        }

        return back()->with('success', 'Supplier payment reversed and payables restored.');
    }

    private function supplierPayment(PaymentVoucher $payment): void
    {
        abort_unless($payment->supplier_id !== null && $payment->expense_purpose === null, 404);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user('admin');
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request, PaymentVoucher $payment): array
    {
        $user = $this->actor($request);

        return [
            'payment' => [
                'id' => $payment->id,
                'voucher_number' => $payment->voucher_number,
                'supplier' => $payment->supplier?->only(['id', 'name', 'tax_id']),
                'account' => $payment->account->only(['id', 'code', 'name']),
                'amount' => $payment->amount,
                'wht_rate' => $payment->wht_rate,
                'wht_total' => $payment->wht_total,
                'net_total' => $payment->net_total,
                'currency' => $payment->currency,
                'description' => $payment->description,
                'payment_method' => $payment->payment_method,
                'payment_reference' => $payment->payment_reference,
                'payment_date' => $payment->payment_date?->toDateString(),
                'status' => $payment->status,
                'prepared_by' => $payment->preparer->only(['id', 'name']),
                'submitted_by' => $payment->submitter?->only(['id', 'name']),
                'approved_by' => $payment->approver?->only(['id', 'name']),
                'confirmed_by' => $payment->confirmer?->only(['id', 'name']),
                'reversed_by' => $payment->reverser?->only(['id', 'name']),
                'prepared_at' => $payment->created_at?->toIso8601String(),
                'submitted_at' => $payment->submitted_at?->toIso8601String(),
                'approved_at' => $payment->approved_at?->toIso8601String(),
                'confirmed_at' => $payment->confirmed_at?->toIso8601String(),
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'reversed_at' => $payment->reversed_at?->toIso8601String(),
                'reversal_reason' => $payment->reversal_reason,
                'journal_entry_id' => $payment->journal_entry_id,
                'reversal_journal_entry_id' => $payment->reversal_journal_entry_id,
            ],
            'allocations' => $payment->paymentAllocations->map(fn ($allocation): array => [
                'id' => $allocation->id,
                'supplier_payable_id' => $allocation->supplier_payable_id,
                'document_type' => $allocation->supplierPayable->document_type,
                'document_number' => $allocation->supplierPayable->document_number,
                'outstanding' => $allocation->supplierPayable->outstanding_amount,
                'amount' => $allocation->amount,
                'wht_amount' => $allocation->wht_amount,
                'wht_remitted' => $allocation->wht_remittance_items_sum_amount ?? '0.0000',
                'reversal_of_id' => $allocation->reversal_of_id,
            ])->values(),
            'attempts' => $payment->attempts->map(fn ($attempt): array => [
                'id' => $attempt->id,
                'attempt_type' => $attempt->attempt_type,
                'attempt_number' => $attempt->attempt_number,
                'status' => $attempt->status,
                'payment_reference' => $attempt->payment_reference,
                'failure_reason' => $attempt->failure_reason,
                'created_by' => $attempt->creator->only(['id', 'name']),
                'created_at' => $attempt->created_at->toIso8601String(),
            ])->values(),
            'authId' => $user->id,
            'canPrepare' => $user->can('accounting.supplier-payments.prepare'),
            'canApprove' => $user->can('accounting.supplier-payments.approve'),
            'canConfirm' => $user->can('accounting.supplier-payments.confirm'),
            'canReverse' => $user->can('accounting.supplier-payments.reverse'),
            'canRemitWht' => $user->can('accounting.supplier-wht.remit'),
        ];
    }
}
