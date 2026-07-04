<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LedgerLine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ReportingController extends Controller
{
    public function index()
    {
        return Inertia::render('admin/reporting/index');
    }

    public function trialBalance(Request $request)
    {
        // A Trial Balance lists all accounts with their total debits and credits.
        // For a specific period or all time.
        $query = LedgerLine::with('account');

        if ($request->has('start_date')) {
            $query->whereDate('recorded_at', '>=', $request->start_date);
        }
        if ($request->has('end_date')) {
            $query->whereDate('recorded_at', '<=', $request->end_date);
        }

        $lines = $query->select('account_id',
            DB::raw("SUM(CASE WHEN type = 'debit' THEN amount ELSE 0 END) as total_debit"),
            DB::raw("SUM(CASE WHEN type = 'credit' THEN amount ELSE 0 END) as total_credit"))
            ->groupBy('account_id')
            ->get();

        $accounts = $lines->map(function ($line) {
            return [
                'code' => $line->account->code,
                'name' => $line->account->name,
                'type' => $line->account->type,
                'debit' => $line->total_debit,
                'credit' => $line->total_credit,
            ];
        })->sortBy('code')->values();

        $totalDebit = $accounts->sum('debit');
        $totalCredit = $accounts->sum('credit');

        return Inertia::render('admin/reporting/trial-balance', [
            'accounts' => $accounts,
            'totals' => [
                'debit' => $totalDebit,
                'credit' => $totalCredit,
            ],
        ]);
    }

    public function incomeStatement(Request $request)
    {
        // Income Statement: Revenue - Expenses over a period.
        $query = LedgerLine::whereHas('account', function ($q) {
            $q->whereIn('type', ['revenue', 'expense']);
        })->with('account');

        if ($request->has('start_date')) {
            $query->whereDate('recorded_at', '>=', $request->start_date);
        }
        if ($request->has('end_date')) {
            $query->whereDate('recorded_at', '<=', $request->end_date);
        }

        $lines = $query->select('account_id',
            DB::raw("SUM(CASE WHEN type = 'debit' THEN amount ELSE 0 END) as total_debit"),
            DB::raw("SUM(CASE WHEN type = 'credit' THEN amount ELSE 0 END) as total_credit"))
            ->groupBy('account_id')
            ->get();

        $revenues = [];
        $expenses = [];
        $totalRevenue = 0;
        $totalExpense = 0;

        foreach ($lines as $line) {
            // For revenue, normal balance is credit. So net = credit - debit.
            if ($line->account->type === 'revenue') {
                $net = $line->total_credit - $line->total_debit;
                $revenues[] = ['name' => $line->account->name, 'amount' => $net];
                $totalRevenue += $net;
            }
            // For expense, normal balance is debit. So net = debit - credit.
            elseif ($line->account->type === 'expense') {
                $net = $line->total_debit - $line->total_credit;
                $expenses[] = ['name' => $line->account->name, 'amount' => $net];
                $totalExpense += $net;
            }
        }

        return Inertia::render('admin/reporting/income-statement', [
            'revenues' => $revenues,
            'expenses' => $expenses,
            'total_revenue' => $totalRevenue,
            'total_expense' => $totalExpense,
            'net_income' => $totalRevenue - $totalExpense,
        ]);
    }

    public function balanceSheet(Request $request)
    {
        // Balance Sheet: Assets = Liabilities + Equity at a specific point in time.
        // We look at all transactions up to end_date (or today).
        $endDate = $request->input('end_date', now()->toDateString());

        $query = LedgerLine::whereHas('account', function ($q) {
            $q->whereIn('type', ['asset', 'liability', 'equity']);
        })->with('account')
            ->whereDate('recorded_at', '<=', $endDate);

        $lines = $query->select('account_id',
            DB::raw("SUM(CASE WHEN type = 'debit' THEN amount ELSE 0 END) as total_debit"),
            DB::raw("SUM(CASE WHEN type = 'credit' THEN amount ELSE 0 END) as total_credit"))
            ->groupBy('account_id')
            ->get();

        $assets = [];
        $liabilities = [];
        $equity = [];
        $totalAssets = 0;
        $totalLiabilities = 0;
        $totalEquity = 0;

        foreach ($lines as $line) {
            if ($line->account->type === 'asset') {
                $net = $line->total_debit - $line->total_credit;
                $assets[] = ['name' => $line->account->name, 'amount' => $net];
                $totalAssets += $net;
            } elseif ($line->account->type === 'liability') {
                $net = $line->total_credit - $line->total_debit;
                $liabilities[] = ['name' => $line->account->name, 'amount' => $net];
                $totalLiabilities += $net;
            } elseif ($line->account->type === 'equity') {
                $net = $line->total_credit - $line->total_debit;
                $equity[] = ['name' => $line->account->name, 'amount' => $net];
                $totalEquity += $net;
            }
        }

        // Net income is also part of retained earnings (equity)
        $netIncomeQuery = LedgerLine::whereHas('account', function ($q) {
            $q->whereIn('type', ['revenue', 'expense']);
        })->whereDate('recorded_at', '<=', $endDate)->get();

        $netIncome = 0;
        foreach ($netIncomeQuery as $line) {
            if ($line->account->type === 'revenue') {
                $netIncome += ($line->type === 'credit' ? $line->amount : -$line->amount);
            } elseif ($line->account->type === 'expense') {
                $netIncome -= ($line->type === 'debit' ? $line->amount : -$line->amount);
            }
        }

        $equity[] = ['name' => 'Retained Earnings (Net Income)', 'amount' => $netIncome];
        $totalEquity += $netIncome;

        return Inertia::render('admin/reporting/balance-sheet', [
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'total_assets' => $totalAssets,
            'total_liabilities' => $totalLiabilities,
            'total_equity' => $totalEquity,
            'total_liabilities_and_equity' => $totalLiabilities + $totalEquity,
        ]);
    }
}
