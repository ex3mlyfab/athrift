<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Accounting\Exceptions\ClosedPeriodException;
use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\ApplySupplierAdvanceRequest;
use App\Http\Requests\Admin\Accounting\ApproveSupplierAdvanceRequest;
use App\Http\Requests\Admin\Accounting\CancelSupplierAdvanceRequest;
use App\Http\Requests\Admin\Accounting\RefundSupplierAdvanceRequest;
use App\Http\Requests\Admin\Accounting\StoreSupplierAdvanceRequest;
use App\Http\Requests\Admin\Accounting\SubmitSupplierAdvanceRequest;
use App\Models\Account;
use App\Models\AccountMapping;
use App\Models\ActivityLog;
use App\Models\Supplier;
use App\Models\SupplierAdvance;
use App\Models\SupplierAdvanceApplication;
use App\Models\SupplierAdvanceTransaction;
use App\Models\SupplierPayable;
use App\Models\User;
use App\Services\SupplierAdvanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SupplierAdvanceController extends Controller
{
    public function index(Request $request): Response
    {
        $query = SupplierAdvance::query()
            ->with(['supplier:id,name', 'account:id,code,name'])
            ->latest('created_at');

        $query
            ->when($request->filled('supplier_id'), fn (Builder $query): Builder => $query->where('supplier_id', $request->string('supplier_id')))
            ->when($request->filled('status'), fn (Builder $query): Builder => $query->where('status', $request->string('status')))
            ->when($request->filled('search'), function (Builder $query) use ($request): Builder {
                $search = '%'.$request->string('search')->trim().'%';

                return $query->where(function (Builder $query) use ($search): Builder {
                    return $query
                        ->where('advance_number', 'like', $search)
                        ->orWhereHas('supplier', fn (Builder $supplier): Builder => $supplier->where('name', 'like', $search));
                });
            });

        return Inertia::render('admin/accounting/supplier-advances/index', [
            'advances' => $query->paginate(20)->through(fn (SupplierAdvance $advance): array => [
                ...$this->advancePayload($advance),
                'available' => $advance->availableKobo() / 100,
            ])->withQueryString(),
            'suppliers' => Supplier::query()->select(['id', 'name'])->orderBy('name')->get(),
            'filters' => [
                'supplier_id' => $request->string('supplier_id')->toString(),
                'status' => $request->string('status')->toString(),
                'search' => $request->string('search')->toString(),
            ],
            'canManage' => $this->can('accounting.supplier-advances.manage'),
            'canApprove' => $this->can('accounting.supplier-advances.approve'),
            'canApply' => $this->can('accounting.supplier-advances.apply'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/accounting/supplier-advances/create', $this->formOptions());
    }

    public function store(StoreSupplierAdvanceRequest $request, SupplierAdvanceService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->create($request->validated(), $this->actor($request)),
            'The supplier advance could not be created.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.supplier-advances.show', $result)
            ->with('success', 'Supplier advance saved as a draft. No cash or ledger entry was recorded.');
    }

    public function show(Request $request, SupplierAdvance $advance, SupplierAdvanceService $service): Response
    {
        $advance->load([
            'supplier:id,code,name',
            'account:id,code,name',
            'preparer:id,first_name,last_name',
            'approver:id,first_name,last_name',
            'transactions.application.payable:id,document_number',
            'transactions.account:id,code,name',
            'transactions.journalEntry:id,reference,status',
        ]);
        $payables = SupplierPayable::query()
            ->where('supplier_id', $advance->supplier_id)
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
            ->forSubject(SupplierAdvance::class, $advance->id)
            ->with('actor:id,first_name,last_name')
            ->latest('occurred_at')
            ->limit(30)
            ->get();

        return Inertia::render('admin/accounting/supplier-advances/show', [
            'advance' => [
                ...$this->advancePayload($advance),
                'available' => $advance->availableKobo() / 100,
                'description' => $advance->description,
                'supplier_snapshot' => $advance->supplier_snapshot,
                'prepared_by' => $advance->prepared_by,
                'submitted_by' => $advance->submitted_by,
                'approved_by' => $advance->approved_by,
                'cancellation_reason' => $advance->cancellation_reason,
                'journal_entry_id' => $advance->journal_entry_id,
            ],
            'transactions' => $advance->transactions->sortByDesc('created_at')->values()->map(fn (SupplierAdvanceTransaction $transaction): array => [
                'id' => $transaction->id,
                'type' => $transaction->type,
                'direction' => $transaction->direction,
                'amount' => $transaction->amountKobo() / 100,
                'balance_after' => $transaction->balanceAfterKobo() / 100,
                'reason' => $transaction->reason,
                'created_at' => $transaction->created_at->toIso8601String(),
                'application_number' => $transaction->application?->application_number,
                'document_number' => $transaction->payable?->document_number,
                'account' => $transaction->account?->only(['code', 'name']),
                'journal_entry_number' => $transaction->journalEntry?->reference,
            ]),
            'payables' => $payables,
            'accounts' => $this->paymentAccounts(),
            'activities' => $activities,
            'authId' => $request->user('admin')?->id,
            'canManage' => $this->can('accounting.supplier-advances.manage'),
            'canApprove' => $this->can('accounting.supplier-advances.approve'),
            'canApply' => $this->can('accounting.supplier-advances.apply'),
            'reconciliation' => $service->reconcileSupplier($advance->supplier_id),
        ]);
    }

    public function submit(SubmitSupplierAdvanceRequest $request, SupplierAdvance $advance, SupplierAdvanceService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->submit($advance, $this->actor($request)),
            'The supplier advance could not be submitted.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.supplier-advances.show', $advance)
            ->with('success', 'Supplier advance submitted for approval.');
    }

    public function approve(ApproveSupplierAdvanceRequest $request, SupplierAdvance $advance, SupplierAdvanceService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->approve($advance, $this->actor($request)),
            'The supplier advance could not be approved.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.supplier-advances.show', $advance)
            ->with('success', 'Supplier advance approved and posted. The unapplied balance is now available.');
    }

    public function cancel(CancelSupplierAdvanceRequest $request, SupplierAdvance $advance, SupplierAdvanceService $service): RedirectResponse
    {
        $data = $request->validated();
        $result = $this->execute(
            fn () => $service->cancel($advance, $this->actor($request), $data['reason']),
            'The supplier advance could not be cancelled.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.supplier-advances.show', $advance)
            ->with('success', 'Supplier advance cancelled.');
    }

    public function apply(ApplySupplierAdvanceRequest $request, SupplierAdvance $advance, SupplierAdvanceService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->apply($advance, $request->validated(), $this->actor($request)),
            'The supplier advance could not be applied.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.supplier-advances.show', $advance)
            ->with('success', 'Advance applied to the selected payable. No cash moved.');
    }

    public function refund(RefundSupplierAdvanceRequest $request, SupplierAdvance $advance, SupplierAdvanceService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->refund($advance, $request->validated(), $this->actor($request)),
            'The supplier advance refund could not be recorded.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.supplier-advances.show', $advance)
            ->with('success', 'Supplier advance refund recorded.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'suppliers' => Supplier::query()->where('status', 'active')->select(['id', 'name'])->orderBy('name')->get(),
            'accounts' => $this->paymentAccounts(),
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
    private function advancePayload(SupplierAdvance $advance): array
    {
        return [
            'id' => $advance->id,
            'advance_number' => $advance->advance_number,
            'supplier_id' => $advance->supplier_id,
            'supplier' => $advance->supplier?->only(['id', 'name']),
            'account' => $advance->account?->only(['id', 'code', 'name']),
            'amount' => $advance->amountKobo() / 100,
            'payment_date' => $advance->payment_date->toDateString(),
            'status' => $advance->status,
            'prepared_by' => $advance->prepared_by,
            'submitted_by' => $advance->submitted_by,
            'approved_by' => $advance->approved_by,
            'created_at' => $advance->created_at->toIso8601String(),
        ];
    }

    private function actor(Request $request): User
    {
        $actor = $request->user('admin');
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function execute(callable $operation, string $message): SupplierAdvance|SupplierAdvanceApplication|SupplierAdvanceTransaction|RedirectResponse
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
