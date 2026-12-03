<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Accounting\Exceptions\ClosedPeriodException;
use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\StorePaymentVoucherRequest;
use App\Models\Account;
use App\Models\AccountMapping;
use App\Models\PaymentVoucher;
use App\Models\User;
use App\Services\SupplierPaymentVoucherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PaymentVoucherController extends Controller
{
    public function index(Request $request): Response
    {
        $query = PaymentVoucher::whereNotNull('expense_purpose')->with([
            'supplier:id,name',
            'account:id,code,name',
            'grn:id,grn_number',
        ])->latest();

        if ($request->filled('period')) {
            $period = $request->period;
            if ($period === 'today') {
                $query->whereDate('created_at', today());
            } elseif ($period === 'this_week') {
                $query->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]);
            } elseif ($period === 'this_month') {
                $query->whereMonth('created_at', now()->month)
                    ->whereYear('created_at', now()->year);
            } elseif ($period === 'last_month') {
                $query->whereMonth('created_at', now()->subMonth()->month)
                    ->whereYear('created_at', now()->subMonth()->year);
            } elseif ($period === 'this_year') {
                $query->whereYear('created_at', now()->year);
            } elseif ($period === 'last_year') {
                $query->whereYear('created_at', now()->subYear()->year);
            }
        }

        $vouchers = $query->get();

        return Inertia::render('admin/accounting/vouchers/index', [
            'vouchers' => $vouchers,
        ]);
    }

    public function create(): Response
    {
        $paymentAccountIds = AccountMapping::query()
            ->whereIn('purpose', (array) config('procurement.payment_account_purposes'))
            ->pluck('account_id');
        $accounts = Account::query()
            ->whereIn('id', $paymentAccountIds)
            ->where('is_active', true)
            ->where('is_postable', true)
            ->orderBy('name')
            ->get();

        return Inertia::render('admin/accounting/vouchers/create', [
            'accounts' => $accounts,
            'expensePurposes' => (array) config('procurement.voucher_expense_purposes'),
        ]);
    }

    public function store(StorePaymentVoucherRequest $request, SupplierPaymentVoucherService $service): RedirectResponse
    {
        $actor = $request->user('admin');

        abort_unless($actor instanceof User, 403);

        try {
            $service->create($request->validated(), $actor);
        } catch (ClosedPeriodException|IdempotencyConflictException|InvalidProcurementStateException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()])->withInput();
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['error' => 'The payment voucher could not be recorded. No financial changes were made.'])->withInput();
        }

        return redirect()->route('admin.accounting.vouchers.index')
            ->with('success', 'Payment Voucher created and posted successfully.');
    }
}
