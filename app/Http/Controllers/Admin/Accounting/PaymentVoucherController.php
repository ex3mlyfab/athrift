<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\GoodsReceivedNote;
use App\Models\PaymentVoucher;
use App\Models\Supplier;
use App\Services\AccountingService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PaymentVoucherController extends Controller
{
    public function index(Request $request): Response
    {
        $query = PaymentVoucher::with(['supplier', 'account', 'grn'])->latest();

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
        $suppliers = Supplier::orderBy('name')->get();
        // typically payment vouchers are paid from bank/cash accounts (asset types)
        $accounts = Account::whereIn('type', ['asset', 'bank', 'cash'])->orderBy('name')->get();

        // Fallback if no specific type is found, just fetch all for now or modify as needed
        if ($accounts->isEmpty()) {
            $accounts = Account::orderBy('name')->get();
        }

        // Fetch outstanding GRNs
        $outstandingGrns = GoodsReceivedNote::where('status', 'confirmed')
            ->whereDoesntHave('paymentVoucher')
            ->with(['items' => function ($q) {
                // Calculate total for frontend
            }])
            ->get()
            ->map(function ($grn) {
                $total = $grn->items->sum(fn ($item) => $item->quantity * $item->unit_cost);

                return [
                    'id' => $grn->id,
                    'supplier_id' => $grn->supplier_id,
                    'grn_number' => $grn->grn_number,
                    'total' => $total,
                ];
            });

        return Inertia::render('admin/accounting/vouchers/create', [
            'suppliers' => $suppliers,
            'accounts' => $accounts,
            'outstandingGrns' => $outstandingGrns,
        ]);
    }

    public function store(Request $request, AccountingService $accountingService)
    {
        $validated = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'account_id' => 'required|exists:accounts,id',
            'grn_id' => 'nullable|exists:goods_received_notes,id',
            'amount' => 'required|numeric|min:0.01',
            'description' => 'required|string',
            'paid_at' => 'nullable|date',
        ]);

        $voucher = new PaymentVoucher($validated);
        $voucher->voucher_number = 'PV-'.strtoupper(Str::random(6));
        $voucher->currency = 'NGN';
        $voucher->status = 'paid'; // Mark as paid for immediate impact
        $voucher->prepared_by = auth()->id();
        $voucher->save();

        // If linked to GRN, mark the GRN as paid or link it
        if ($voucher->grn_id) {
            $grn = GoodsReceivedNote::find($voucher->grn_id);
            if ($grn) {
                // You could add a status update here if GRN has a paid status
                // $grn->status = 'paid';
                // $grn->save();
            }
        }

        // Post accounting entries
        $accountingService->recordPaymentVoucher($voucher);

        return redirect()->route('admin.accounting.vouchers.index')
            ->with('success', 'Payment Voucher created and posted successfully.');
    }
}
