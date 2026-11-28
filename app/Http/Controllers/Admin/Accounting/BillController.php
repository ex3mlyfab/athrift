<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Supplier;
use App\Services\AccountingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BillController extends Controller
{
    private const PURPOSES = [
        'inventory' => 'Inventory',
        'expense.admin' => 'Administrative Expense',
        'expense.bank_charges' => 'Bank Charges',
        'expense.interest' => 'Interest Expense',
        'expense.software' => 'Software Expense',
    ];

    public function index(Request $request): Response
    {
        $query = Invoice::with('supplier')->whereNotNull('supplier_id')->latest('issue_date');

        if ($request->filled('period')) {
            $period = $request->period;
            if ($period === 'today') {
                $query->whereDate('issue_date', today());
            } elseif ($period === 'this_week') {
                $query->whereBetween('issue_date', [now()->startOfWeek(), now()->endOfWeek()]);
            } elseif ($period === 'this_month') {
                $query->whereMonth('issue_date', now()->month)
                    ->whereYear('issue_date', now()->year);
            } elseif ($period === 'last_month') {
                $query->whereMonth('issue_date', now()->subMonth()->month)
                    ->whereYear('issue_date', now()->subMonth()->year);
            } elseif ($period === 'this_year') {
                $query->whereYear('issue_date', now()->year);
            } elseif ($period === 'last_year') {
                $query->whereYear('issue_date', now()->subYear()->year);
            }
        }

        $bills = $query->get();

        return Inertia::render('admin/accounting/bills/index', [
            'bills' => $bills,
        ]);
    }

    public function create(): Response
    {
        $suppliers = Supplier::orderBy('name')->get();

        return Inertia::render('admin/accounting/bills/create', [
            'suppliers' => $suppliers,
            'purposes' => self::PURPOSES,
        ]);
    }

    public function store(Request $request, AccountingService $accountingService): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'issue_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:issue_date',
            'amount' => 'required|numeric|min:0.01',
            'purpose' => ['required', 'string', Rule::in(array_keys(self::PURPOSES))],
            'notes' => 'nullable|string',
            'reference' => 'nullable|string|max:255',
        ]);

        try {
            DB::transaction(function () use ($validated, $accountingService): void {
                $invoice = Invoice::create([
                    'supplier_id' => $validated['supplier_id'],
                    'reference' => $validated['reference'] ?? 'BILL-'.strtoupper(Str::random(6)),
                    'issue_date' => $validated['issue_date'],
                    'due_date' => $validated['due_date'],
                    'amount' => $validated['amount'],
                    'purpose' => $validated['purpose'],
                    'currency' => 'NGN',
                    'status' => 'sent',
                    'notes' => $validated['notes'] ?? null,
                ]);

                $accountingService->recordBillReceived($invoice);
            });
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()])->withInput();
        }

        return redirect()->route('admin.accounting.bills.index')->with('success', 'Bill recorded and posted to the ledger.');
    }

    public function show(Invoice $bill): Response
    {
        $bill->load('supplier');

        return Inertia::render('admin/accounting/bills/show', [
            'bill' => $bill,
        ]);
    }
}
