<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Accounting\LedgerService;
use App\Http\Controllers\Controller;
use App\Models\Dividend;
use App\Models\DividendAllocation;
use App\Models\MemberFine;
use App\Models\ShareTransaction;
use App\Services\ShareService;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EquityController extends Controller
{
    public function index(LedgerService $ledger, ShareService $shares): Response
    {
        $holdings = $shares->holdingsByMember();

        $admin = auth('admin')->user();

        return Inertia::render('admin/equity/index', [
            'balances' => [
                'share_capital' => $ledger->balance('equity.share_capital'),
                'retained' => $ledger->balance('equity.retained'),
                'reserve' => $ledger->balance('equity.reserve'),
                'dividend_payable' => $ledger->balance('dividend.payable'),
                'fines_revenue' => $ledger->balance('revenue.fines'),
            ],
            'summary' => [
                'total_shares' => array_sum($holdings),
                'shareholders' => count($holdings),
                'pending_dividends' => (float) DividendAllocation::query()
                    ->where('status', DividendAllocation::STATUS_PENDING)
                    ->sum('amount'),
                'pending_allocations' => DividendAllocation::query()
                    ->where('status', DividendAllocation::STATUS_PENDING)
                    ->count(),
                'fines_this_year' => (float) MemberFine::query()
                    ->whereYear('created_at', now()->year)
                    ->sum('amount'),
            ],
            'parValue' => $shares->parValue(),
            'dividends' => Dividend::query()
                ->orderByDesc('basis_date')
                ->limit(5)
                ->get(['id', 'reference', 'financial_year', 'basis_date', 'total_amount', 'status']),
            'recentShares' => ShareTransaction::query()
                ->with('user:id,first_name,last_name')
                ->latest('created_at')
                ->limit(5)
                ->get(),
            'can' => [
                'manage' => $admin !== null && Gate::forUser($admin)->allows('equity.shares.manage'),
            ],
        ]);
    }
}
