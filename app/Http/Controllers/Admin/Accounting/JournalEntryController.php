<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Accounting\AccountMappingResolver;
use App\Accounting\Exceptions\ClosedPeriodException;
use App\Accounting\Exceptions\NonPostableAccountException;
use App\Accounting\Exceptions\UnbalancedJournalException;
use App\Accounting\Exceptions\UnmappedPurposeException;
use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\JournalEntry;
use Athrift\Shared\Domain\Money;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class JournalEntryController extends Controller
{
    public function index(Request $request): Response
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

    public function create(): Response
    {
        $accounts = Account::where('is_active', true)
            ->where('is_postable', true)
            ->orderBy('code')
            ->get();

        return Inertia::render('admin/accounting/journals/create', [
            'accounts' => $accounts,
        ]);
    }

    public function store(Request $request, LedgerService $ledger, AccountMappingResolver $mappings): RedirectResponse
    {
        $validated = $request->validate([
            'description' => 'required|string|max:255',
            'transaction_date' => 'required|date',
            'lines' => 'required|array|min:2',
            'lines.*.account_id' => 'required|exists:accounts,id',
            'lines.*.type' => 'required|in:debit,credit',
            'lines.*.amount' => 'required|numeric|min:0.01',
        ]);

        try {
            /** @var array<int, array{account_id: string, type: string, amount: string}> $rawLines */
            $rawLines = $validated['lines'];

            $lines = array_values(array_map(function (array $line) use ($mappings): JournalLine {
                $purpose = $mappings->purposeForAccount($line['account_id']);
                $amount = Money::ofNaira($line['amount'])->toDecimal();

                return $line['type'] === 'debit'
                    ? JournalLine::debit($purpose, $amount)
                    : JournalLine::credit($purpose, $amount);
            }, $rawLines));

            $ledger->post(new JournalPayload(
                date: Carbon::parse($validated['transaction_date']),
                memo: $validated['description'],
                lines: $lines,
                idempotencyKey: 'journal.manual:'.Str::ulid(),
                actorId: auth('admin')->id() ?? auth()->id(),
            ));
        } catch (UnbalancedJournalException|ClosedPeriodException|NonPostableAccountException|UnmappedPurposeException|InvalidArgumentException $exception) {
            return back()->withErrors(['lines' => $exception->getMessage()]);
        }

        return redirect()->route('admin.accounting.journals.index')->with('success', 'Journal entry created successfully.');
    }
}
