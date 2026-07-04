<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\JournalEntry;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index()
    {
        $accounts = Account::select('id', 'type', 'code')
            ->with(['ledgerLines' => function ($query) {
                $query->latest('recorded_at')->limit(1);
            }])->get();

        $totalAssets = 0;
        $totalLiabilities = 0;
        $totalEquity = 0;
        $totalRevenue = 0;
        $totalExpense = 0;
        $pettyCashBalance = 0;

        foreach ($accounts as $account) {
            $balance = $account->ledgerLines->first()?->balance_after ?? 0;

            switch ($account->type) {
                case 'asset':
                    $totalAssets += $balance;
                    break;
                case 'liability':
                    $totalLiabilities += $balance;
                    break;
                case 'equity':
                    $totalEquity += $balance;
                    break;
                case 'revenue':
                    $totalRevenue += $balance;
                    break;
                case 'expense':
                    $totalExpense += $balance;
                    break;
            }

            if ($account->code === '1100') {
                $pettyCashBalance = $balance;
            }
        }

        $netIncome = $totalRevenue - $totalExpense;

        $accountsPayable = Invoice::whereNotNull('supplier_id')->where('status', 'pending')->sum('amount');

        $recentActivity = JournalEntry::with('creator')->latest('transaction_date')->take(5)->get();

        return Inertia::render('admin/accounting/dashboard', [
            'totalAssets' => $totalAssets,
            'totalLiabilities' => $totalLiabilities,
            'netIncome' => $netIncome,
            'accountsPayable' => (float) $accountsPayable,
            'pettyCashBalance' => $pettyCashBalance,
            'recentActivity' => $recentActivity,
        ]);
    }
}
