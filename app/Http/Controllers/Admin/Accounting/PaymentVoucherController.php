<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\GoodsReceivedNote;
use App\Models\GoodsReceivedNoteItem;
use App\Models\PaymentVoucher;
use App\Models\Supplier;
use App\Services\AccountingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PaymentVoucherController extends Controller
{
    private const EXPENSE_PURPOSES = [
        'expense.admin' => 'Administrative Expense',
        'expense.bank_charges' => 'Bank Charges',
        'expense.interest' => 'Interest Expense',
        'expense.software' => 'Software Expense',
    ];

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
            ->map(function (GoodsReceivedNote $grn) {
                $total = $grn->items->sum(fn (GoodsReceivedNoteItem $item): float => (int) $item->quantity * (float) $item->unit_cost);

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
            'expensePurposes' => self::EXPENSE_PURPOSES,
        ]);
    }

    public function store(Request $request, AccountingService $accountingService): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['nullable', 'required_without:expense_purpose', 'exists:suppliers,id'],
            'expense_purpose' => ['nullable', 'required_without:supplier_id', 'string', Rule::in(array_keys(self::EXPENSE_PURPOSES))],
            'account_id' => 'required|exists:accounts,id',
            'grn_id' => 'nullable|exists:goods_received_notes,id',
            'amount' => 'required|numeric|min:0.01',
            'description' => 'required|string',
            'paid_at' => 'nullable|date',
        ]);

        $voucher = new PaymentVoucher($validated);
        $voucher->expense_purpose = $validated['expense_purpose'] ?? null;
        $voucher->voucher_number = 'PV-'.strtoupper(Str::random(6));
        $voucher->currency = 'NGN';
        $voucher->status = 'paid'; // Mark as paid for immediate impact
        $voucher->prepared_by = (string) (auth('admin')->id() ?? auth()->id());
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
