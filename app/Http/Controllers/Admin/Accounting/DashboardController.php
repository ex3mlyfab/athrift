<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountMapping;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Services\ProcurementReportService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly ProcurementReportService $procurement,
    ) {}

    public function index(): Response
    {
        $accounts = Account::select('id', 'type', 'code')
            ->orderBy('code')
            ->with(['ledgerLines' => function ($query) {
                $query->latest('recorded_at')->limit(1);
            }])->get();

        $totalAssets = 0;
        $totalLiabilities = 0;
        $totalEquity = 0;
        $totalRevenue = 0;
        $totalExpense = 0;
        $pettyCashBalance = 0;
        $pettyCashAccountId = AccountMapping::where('purpose', 'cash.petty')->value('account_id');

        foreach ($accounts as $account) {
            /** @var LedgerLine|null $latestLine */
            $latestLine = $account->ledgerLines->first();
            $balance = (float) ($latestLine->balance_after ?? 0);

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

            if ($pettyCashAccountId !== null && $account->id === $pettyCashAccountId) {
                $pettyCashBalance = $balance;
            }
        }

        $netIncome = $totalRevenue - $totalExpense;

        $procurement = $this->procurement->dashboard(today());
        $accountsPayable = $procurement['accounts_payable'];

        $recentActivity = JournalEntry::with('creator')->latest('transaction_date')->take(5)->get();

        return Inertia::render('admin/accounting/dashboard', [
            'totalAssets' => $totalAssets,
            'totalLiabilities' => $totalLiabilities,
            'netIncome' => $netIncome,
            'accountsPayable' => $accountsPayable,
            'pettyCashBalance' => $pettyCashBalance,
            'procurement' => $procurement,
            'recentActivity' => $recentActivity,
        ]);
    }
}
