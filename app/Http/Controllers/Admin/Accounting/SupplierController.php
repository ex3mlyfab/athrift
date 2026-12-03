<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\StoreSupplierRequest;
use App\Http\Requests\Admin\Accounting\UpdateSupplierBankingRequest;
use App\Http\Requests\Admin\Accounting\UpdateSupplierRequest;
use App\Models\ActivityLog;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProcurementReportService;
use App\Services\SupplierMasterService;
use App\Services\SupplierPayableService;
use App\Services\SupplierReconciliationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SupplierController extends Controller
{
    public function __construct(
        private readonly SupplierPayableService $payables,
        private readonly ProcurementReportService $reports,
        private readonly SupplierReconciliationService $reconciliation,
    ) {}

    public function index(): Response
    {
        $suppliers = Supplier::query()
            ->select(['id', 'code', 'name', 'legal_name', 'contact_person', 'email', 'phone', 'status', 'payment_terms_days', 'credit_limit', 'created_at'])
            ->latest()
            ->paginate(15);
        $summaries = $this->payables->summaries($suppliers->pluck('id'));

        return Inertia::render('admin/accounting/suppliers/index', [
            'suppliers' => $suppliers,
            'summaries' => $summaries,
            'canManage' => request()->user('admin')?->can('accounting.suppliers.manage') ?? false,
            'snapshots' => [
                'total' => Supplier::count(),
                'active' => Supplier::where('status', 'active')->count(),
                'inactive' => Supplier::whereIn('status', ['inactive', 'blocked'])->count(),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/accounting/suppliers/create');
    }

    public function store(StoreSupplierRequest $request, SupplierMasterService $service): RedirectResponse
    {
        $actor = $request->user('admin');

        abort_unless($actor instanceof User, 403);

        try {
            $service->create($request->validated(), $actor);
        } catch (InvalidProcurementStateException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()])->withInput();
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['error' => 'The supplier could not be created.'])->withInput();
        }

        return redirect()->route('admin.accounting.suppliers.index')->with('success', 'Supplier created successfully.');
    }

    public function show(Supplier $supplier): Response
    {
        $summary = $this->payables->summaries([$supplier->id])[$supplier->id] ?? [
            'original_kobo' => 0,
            'recognized_kobo' => 0,
            'settled_kobo' => 0,
            'outstanding_kobo' => 0,
        ];
        $canViewBanking = request()->user('admin')?->can('accounting.suppliers.banking.view') ?? false;

        return Inertia::render('admin/accounting/suppliers/show', [
            'supplier' => $this->supplierPayload($supplier, $canViewBanking),
            'summary' => $summary,
            'aging' => $this->payables->aging($supplier->id),
            'reconciliation' => $this->payables->reconcileSupplier($supplier->id),
            'supplierReconciliation' => $this->reconciliation->report(today(), $supplier->id)['suppliers'][0] ?? null,
            'payables' => $supplier->payables()->latest('document_date')->limit(15)->get(),
            'activities' => ActivityLog::query()
                ->forSubject(Supplier::class, $supplier->id)
                ->latest('occurred_at')
                ->limit(10)
                ->get(),
            'canViewBanking' => $canViewBanking,
            'canManage' => request()->user('admin')?->can('accounting.suppliers.manage') ?? false,
            'canApproveBanking' => request()->user('admin')?->can('accounting.suppliers.banking.approve') ?? false,
        ]);
    }

    public function edit(Supplier $supplier): Response
    {
        return Inertia::render('admin/accounting/suppliers/edit', [
            'supplier' => $this->supplierPayload($supplier, false),
        ]);
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier, SupplierMasterService $service): RedirectResponse
    {
        $actor = $request->user('admin');

        abort_unless($actor instanceof User, 403);

        try {
            $service->update($supplier, $request->validated(), $actor);
        } catch (InvalidProcurementStateException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()])->withInput();
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['error' => 'The supplier could not be updated.'])->withInput();
        }

        return redirect()->route('admin.accounting.suppliers.show', $supplier)->with('success', 'Supplier updated successfully.');
    }

    public function banking(Supplier $supplier): Response
    {
        return Inertia::render('admin/accounting/suppliers/banking', [
            'supplier' => $this->supplierPayload($supplier, true),
        ]);
    }

    public function updateBanking(UpdateSupplierBankingRequest $request, Supplier $supplier, SupplierMasterService $service): RedirectResponse
    {
        $actor = $request->user('admin');

        abort_unless($actor instanceof User, 403);

        try {
            $service->updateBanking($supplier, $request->validated(), $actor);
        } catch (InvalidProcurementStateException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()])->withInput();
        }

        return redirect()->route('admin.accounting.suppliers.show', $supplier)->with('success', 'Supplier bank details updated and awaiting approval.');
    }

    public function approveBanking(Request $request, Supplier $supplier, SupplierMasterService $service): RedirectResponse
    {
        $actor = $request->user('admin');

        abort_unless($actor instanceof User, 403);

        try {
            $service->approveBanking($supplier, $actor);
        } catch (InvalidProcurementStateException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()]);
        }

        return redirect()->route('admin.accounting.suppliers.show', $supplier)->with('success', 'Supplier bank details approved.');
    }

    public function statement(Request $request, Supplier $supplier): Response
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $from = $validated['from'] ?? today()->startOfYear()->toDateString();
        $to = $validated['to'] ?? today()->toDateString();

        return Inertia::render('admin/accounting/suppliers/statement', [
            'supplier' => $this->supplierPayload($supplier, false),
            'from' => $from,
            'to' => $to,
            'statement' => $this->reports->statement($supplier, $from, $to),
            'canExport' => $request->user('admin')?->can('reports.procurement.export') ?? false,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function supplierPayload(Supplier $supplier, bool $includeBanking): array
    {
        return [
            'id' => $supplier->id,
            'code' => $supplier->code,
            'name' => $supplier->name,
            'legal_name' => $supplier->legal_name,
            'contact_person' => $supplier->contact_person,
            'email' => $supplier->email,
            'phone' => $supplier->phone,
            'address' => $supplier->address,
            'tax_id' => $supplier->tax_id,
            'status' => $supplier->status,
            'payment_terms_days' => $supplier->payment_terms_days,
            'credit_limit' => $supplier->credit_limit,
            'default_vat_rate' => $supplier->default_vat_rate,
            'default_wht_rate' => $supplier->default_wht_rate,
            'bank_details' => $includeBanking ? $supplier->maskedBankDetails() : null,
            'bank_details_status' => $supplier->bank_details_status,
            'bank_details_updated_by' => $supplier->bank_details_updated_by,
            'bank_details_approved_at' => $supplier->bank_details_approved_at,
        ];
    }
}
