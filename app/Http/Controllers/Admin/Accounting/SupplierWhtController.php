<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Accounting\Exceptions\ClosedPeriodException;
use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\StoreSupplierWhtRemittanceRequest;
use App\Models\Account;
use App\Models\AccountMapping;
use App\Models\Supplier;
use App\Models\SupplierWhtRemittance;
use App\Models\User;
use App\Services\SupplierWhtService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SupplierWhtController extends Controller
{
    public function index(Request $request, SupplierWhtService $service): Response
    {
        $query = SupplierWhtRemittance::query()
            ->with(['supplier:id,name', 'account:id,code,name', 'remitter:id,name'])
            ->latest();

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->input('supplier_id'));
        }

        return Inertia::render('admin/accounting/supplier-payments/wht/index', [
            'remittances' => $query->paginate(20)->withQueryString(),
            'outstanding' => $service->outstandingItems(),
            'suppliers' => Supplier::query()->select(['id', 'name'])->orderBy('name')->get(),
            'filters' => ['supplier_id' => (string) $request->input('supplier_id', '')],
            'canRemit' => $request->user('admin')?->can('accounting.supplier-wht.remit') ?? false,
        ]);
    }

    public function create(Request $request, SupplierWhtService $service): Response
    {
        $supplierId = $request->input('supplier_id');
        $supplier = is_string($supplierId) ? Supplier::query()->find($supplierId) : null;
        $paymentAccountIds = AccountMapping::query()
            ->whereIn('purpose', (array) config('procurement.payment_account_purposes'))
            ->pluck('account_id');

        return Inertia::render('admin/accounting/supplier-payments/wht/create', [
            'suppliers' => Supplier::query()->select(['id', 'name'])->orderBy('name')->get(),
            'accounts' => Account::query()->whereIn('id', $paymentAccountIds)->where('is_active', true)->where('is_postable', true)->orderBy('name')->get(['id', 'code', 'name']),
            'outstanding' => $supplier === null ? [] : $service->outstandingItems($supplier->id),
            'selectedSupplierId' => $supplier->id ?? '',
        ]);
    }

    public function store(StoreSupplierWhtRemittanceRequest $request, SupplierWhtService $service): RedirectResponse
    {
        $actor = $request->user('admin');
        abort_unless($actor instanceof User, 403);

        try {
            $remittance = $service->remit($request->validated(), $actor);
        } catch (ClosedPeriodException|IdempotencyConflictException|InvalidProcurementStateException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()])->withInput();
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['error' => 'The withholding tax remittance could not be recorded. No financial changes were made.'])->withInput();
        }

        return redirect()->route('admin.accounting.supplier-payments.wht.index')
            ->with('success', 'Withholding tax remittance '.$remittance->remittance_number.' recorded.');
    }
}
