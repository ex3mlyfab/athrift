<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Accounting\AccountMappingResolver;
use App\Http\Controllers\Controller;
use App\Models\LedgerLine;
use App\Services\PettyCashService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PettyCashController extends Controller
{
    public function index(Request $request): Response
    {
        $account = app(AccountMappingResolver::class)->resolve('cash.petty');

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

        /** @var LedgerLine|null $latest */
        $latest = LedgerLine::where('account_id', $account->id)->latest('recorded_at')->first();
        $currentBalance = $latest->balance_after ?? '0';

        $inflow = (clone $query)->where('type', 'debit')->sum('amount');
        $outflow = (clone $query)->where('type', 'credit')->sum('amount');

        return Inertia::render('admin/accounting/petty-cash/index', [
            'lines' => $lines,
            'currentBalance' => $currentBalance,
            'inflow' => (float) $inflow,
            'outflow' => (float) $outflow,
            'expensePurposes' => PettyCashService::EXPENSE_PURPOSES,
        ]);
    }

    public function fund(Request $request, PettyCashService $service): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $service->fund(
                (float) $validated['amount'],
                $validated['reference'] ?? null,
                auth('admin')->id(),
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Petty cash funded and posted to the ledger.');
    }

    public function disburse(Request $request, PettyCashService $service): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'purpose' => ['required', 'string', Rule::in(array_keys(PettyCashService::EXPENSE_PURPOSES))],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $service->spend(
                (float) $validated['amount'],
                $validated['purpose'],
                $validated['reference'] ?? null,
                auth('admin')->id(),
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Petty cash expense recorded and posted to the ledger.');
    }
}
