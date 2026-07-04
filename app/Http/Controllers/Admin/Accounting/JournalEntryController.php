<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class JournalEntryController extends Controller
{
    public function index(Request $request)
    {
        $query = JournalEntry::with('creator')->latest('transaction_date');

        if ($request->filled('period')) {
            $period = $request->period;
            if ($period === 'today') {
                $query->whereDate('transaction_date', today());
            } elseif ($period === 'this_week') {
                $query->whereBetween('transaction_date', [now()->startOfWeek(), now()->endOfWeek()]);
            } elseif ($period === 'this_month') {
                $query->whereMonth('transaction_date', now()->month)
                    ->whereYear('transaction_date', now()->year);
            } elseif ($period === 'last_month') {
                $query->whereMonth('transaction_date', now()->subMonth()->month)
                    ->whereYear('transaction_date', now()->subMonth()->year);
            } elseif ($period === 'this_year') {
                $query->whereYear('transaction_date', now()->year);
            } elseif ($period === 'last_year') {
                $query->whereYear('transaction_date', now()->subYear()->year);
            }
        } else {
            if ($request->filled('start_date')) {
                $query->whereDate('transaction_date', '>=', $request->start_date);
            }

            if ($request->filled('end_date')) {
                $query->whereDate('transaction_date', '<=', $request->end_date);
            }
        }

        $journals = $query->get();

        return Inertia::render('admin/accounting/journals/index', [
            'journals' => $journals,
        ]);
    }

    public function create()
    {
        $accounts = Account::where('is_active', true)->orderBy('code')->get();

        return Inertia::render('admin/accounting/journals/create', [
            'accounts' => $accounts,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'description' => 'required|string|max:255',
            'transaction_date' => 'required|date',
            'lines' => 'required|array|min:2',
            'lines.*.account_id' => 'required|exists:accounts,id',
            'lines.*.type' => 'required|in:debit,credit',
            'lines.*.amount' => 'required|numeric|min:0.01',
        ]);

        $debits = collect($request->lines)->where('type', 'debit')->sum('amount');
        $credits = collect($request->lines)->where('type', 'credit')->sum('amount');

        if (round($debits, 2) !== round($credits, 2)) {
            return back()->withErrors(['lines' => 'Total debits must equal total credits.']);
        }

        DB::transaction(function () use ($request) {
            $journal = JournalEntry::create([
                'reference' => 'JRN-'.strtoupper(Str::random(6)),
                'description' => $request->description,
                'transaction_date' => $request->transaction_date,
                'status' => 'posted',
                'created_by' => auth('admin')->id() ?? auth()->id(),
                'posted_at' => now(),
            ]);

            foreach ($request->lines as $line) {
                $account = Account::find($line['account_id']);
                $latestLine = LedgerLine::where('account_id', $account->id)->latest('recorded_at')->first();
                $currentBalance = $latestLine ? $latestLine->balance_after : 0;

                $isDebitIncrease = in_array($account->type, ['asset', 'expense']);

                if ($line['type'] === 'debit') {
                    $change = $isDebitIncrease ? $line['amount'] : -$line['amount'];
                } else {
                    $change = $isDebitIncrease ? -$line['amount'] : $line['amount'];
                }

                $balanceAfter = $currentBalance + $change;

                LedgerLine::create([
                    'journal_entry_id' => $journal->id,
                    'account_id' => $account->id,
                    'type' => $line['type'],
                    'amount' => $line['amount'],
                    'currency' => 'NGN',
                    'balance_after' => $balanceAfter,
                    'recorded_at' => now(),
                ]);
            }
        });

        return redirect()->route('admin.accounting.journals.index')->with('success', 'Journal entry created successfully.');
    }
}
