<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class BillController extends Controller
{
    public function index(Request $request)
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

    public function create()
    {
        $suppliers = Supplier::orderBy('name')->get();

        return Inertia::render('admin/accounting/bills/create', [
            'suppliers' => $suppliers,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'issue_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:issue_date',
            'amount' => 'required|numeric|min:0.01',
            'notes' => 'nullable|string',
            'reference' => 'nullable|string|max:255',
        ]);

        Invoice::create([
            'supplier_id' => $request->supplier_id,
            'reference' => $request->reference ?? 'BILL-'.strtoupper(Str::random(6)),
            'issue_date' => $request->issue_date,
            'due_date' => $request->due_date,
            'amount' => $request->amount,
            'currency' => 'NGN',
            'status' => 'pending',
            'notes' => $request->notes,
        ]);

        return redirect()->route('admin.accounting.bills.index')->with('success', 'Bill created successfully.');
    }

    public function show(Invoice $bill)
    {
        $bill->load('supplier');

        return Inertia::render('admin/accounting/bills/show', [
            'bill' => $bill,
        ]);
    }
}
