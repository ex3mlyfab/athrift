<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\LedgerLine;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PettyCashController extends Controller
{
    public function index(Request $request)
    {
        $account = Account::where('code', '1100')->firstOrFail();

        $query = LedgerLine::with(['journalEntry'])
            ->where('account_id', $account->id)
            ->orderBy('recorded_at', 'desc');

        if ($request->filled('period')) {
            $period = $request->period;
            if ($period === 'today') {
                $query->whereDate('recorded_at', today());
            } elseif ($period === 'this_week') {
                $query->whereBetween('recorded_at', [now()->startOfWeek(), now()->endOfWeek()]);
            } elseif ($period === 'this_month') {
                $query->whereMonth('recorded_at', now()->month)
                    ->whereYear('recorded_at', now()->year);
            } elseif ($period === 'last_month') {
                $query->whereMonth('recorded_at', now()->subMonth()->month)
                    ->whereYear('recorded_at', now()->subMonth()->year);
            } elseif ($period === 'this_year') {
                $query->whereYear('recorded_at', now()->year);
            } elseif ($period === 'last_year') {
                $query->whereYear('recorded_at', now()->subYear()->year);
            }
        } else {
            if ($request->filled('start_date')) {
                $query->whereDate('recorded_at', '>=', $request->start_date);
            }

            if ($request->filled('end_date')) {
                $query->whereDate('recorded_at', '<=', $request->end_date);
            }
        }

        $lines = $query->get();

        $currentBalance = LedgerLine::where('account_id', $account->id)->latest('recorded_at')->first()?->balance_after ?? 0;

        $inflow = (clone $query)->where('type', 'debit')->sum('amount');
        $outflow = (clone $query)->where('type', 'credit')->sum('amount');

        return Inertia::render('admin/accounting/petty-cash/index', [
            'lines' => $lines,
            'currentBalance' => $currentBalance,
            'inflow' => (float) $inflow,
            'outflow' => (float) $outflow,
        ]);
    }
}
