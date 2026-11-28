<?php

namespace App\Services;

use App\Accounting\ReportCache;
use App\Models\Account;
use App\Models\LedgerLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Posted-only financial reports computed from the general ledger.
 *
 * Payloads are cached per fiscal window and keyed by a version that
 * LedgerService bumps on every posting or reversal.
 */
class AccountingReportService
{
    private const CACHE_TTL_SECONDS = 300;

    /**
     * @return array{period: array{start: string, end: string}, accounts: list<array<string, string>>, totals: array<string, string>}
     */
    public function trialBalance(?string $startDate = null, ?string $endDate = null): array
    {
        [$start, $end] = $this->period($startDate, $endDate);

        return Cache::remember(
            ReportCache::key('trial-balance', ['start' => $start, 'end' => $end]),
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->buildTrialBalance($start, $end),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function incomeStatement(?string $startDate = null, ?string $endDate = null): array
    {
        [$start, $end] = $this->period($startDate, $endDate);

        return Cache::remember(
            ReportCache::key('income-statement', ['start' => $start, 'end' => $end]),
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->buildIncomeStatement($start, $end),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function balanceSheet(?string $asOf = null): array
    {
        $end = $this->normaliseDate($asOf) ?? CarbonImmutable::today()->toDateString();

        return Cache::remember(
            ReportCache::key('balance-sheet', ['as_of' => $end]),
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->buildBalanceSheet($end),
        );
    }

    /**
     * @param  array{account_id?: string, member_id?: string, start_date?: string, end_date?: string, limit?: int}  $filters
     * @return list<array<string, mixed>>
     */
    public function ledger(array $filters = []): array
    {
        $normalised = [
            'account_id' => $filters['account_id'] ?? null,
            'member_id' => $filters['member_id'] ?? null,
            'start_date' => $this->normaliseDate($filters['start_date'] ?? null),
            'end_date' => $this->normaliseDate($filters['end_date'] ?? null),
            'limit' => (int) ($filters['limit'] ?? 200),
        ];

        return Cache::remember(
            ReportCache::key('ledger', $normalised),
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->buildLedger($normalised),
        );
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function period(?string $startDate, ?string $endDate): array
    {
        $start = $this->normaliseDate($startDate) ?? CarbonImmutable::today()->startOfMonth()->toDateString();
        $end = $this->normaliseDate($endDate) ?? CarbonImmutable::today()->toDateString();

        return [$start, $end];
    }

    private function normaliseDate(?string $date): ?string
    {
        if ($date === null || trim($date) === '') {
            return null;
        }

        return CarbonImmutable::parse($date, config('app.timezone'))->toDateString();
    }

    /**
     * @return array{period: array{start: string, end: string}, accounts: list<array<string, string>>, totals: array<string, string>}
     */
    private function buildTrialBalance(string $start, string $end): array
    {
        $opening = $this->totalsBefore($start);
        $movements = $this->totalsBetween($start, $end);

        $accounts = [];
        $openingSigned = 0.0;
        $debits = 0.0;
        $credits = 0.0;
        $closingSigned = 0.0;

        foreach (Account::query()->orderBy('code')->get() as $account) {
            $openDebit = (float) ($opening[$account->id]->debit_total ?? 0);
            $openCredit = (float) ($opening[$account->id]->credit_total ?? 0);
            $debit = (float) ($movements[$account->id]->debit_total ?? 0);
            $credit = (float) ($movements[$account->id]->credit_total ?? 0);

            $openNet = $openDebit - $openCredit;
            $closeNet = $openNet + $debit - $credit;

            if (abs($openNet) < 0.005 && abs($debit) < 0.005 && abs($credit) < 0.005) {
                continue;
            }

            $normalDebit = $account->normal_balance === 'debit';

            $accounts[] = [
                'code' => $account->code,
                'name' => $account->name,
                'type' => $account->type,
                'opening' => $this->money($normalDebit ? $openNet : -$openNet),
                'debit' => $this->money($debit),
                'credit' => $this->money($credit),
                'closing' => $this->money($normalDebit ? $closeNet : -$closeNet),
            ];

            $openingSigned += $openNet;
            $debits += $debit;
            $credits += $credit;
            $closingSigned += $closeNet;
        }

        return [
            'period' => ['start' => $start, 'end' => $end],
            'accounts' => $accounts,
            'totals' => [
                'opening' => $this->money($openingSigned),
                'debit' => $this->money($debits),
                'credit' => $this->money($credits),
                'closing' => $this->money($closingSigned),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildIncomeStatement(string $start, string $end): array
    {
        $current = $this->statementSection($start, $end);

        $length = CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) + 1;
        $comparativeEnd = CarbonImmutable::parse($start)->subDay();
        $comparativeStart = $comparativeEnd->subDays($length - 1);
        $comparative = $this->statementSection($comparativeStart->toDateString(), $comparativeEnd->toDateString());

        return [
            'period' => ['start' => $start, 'end' => $end],
            ...$current,
            'comparative' => [
                'period' => ['start' => $comparativeStart->toDateString(), 'end' => $comparativeEnd->toDateString()],
                ...$comparative,
            ],
        ];
    }

    /**
     * @return array{revenues: list<array{name: string, amount: string}>, expenses: list<array{name: string, amount: string}>, total_revenue: string, total_expense: string, net_income: string}
     */
    private function statementSection(string $start, string $end): array
    {
        $movements = $this->totalsBetween($start, $end);
        $accounts = Account::query()
            ->whereIn('type', ['revenue', 'expense'])
            ->orderBy('code')
            ->get();

        $revenues = [];
        $expenses = [];
        $totalRevenue = 0.0;
        $totalExpense = 0.0;

        foreach ($accounts as $account) {
            $debit = (float) ($movements[$account->id]->debit_total ?? 0);
            $credit = (float) ($movements[$account->id]->credit_total ?? 0);

            if ($account->type === 'revenue') {
                $net = $credit - $debit;

                if (abs($net) >= 0.005) {
                    $revenues[] = ['name' => $account->name, 'amount' => $this->money($net)];
                    $totalRevenue += $net;
                }

                continue;
            }

            $net = $debit - $credit;

            if (abs($net) >= 0.005) {
                $expenses[] = ['name' => $account->name, 'amount' => $this->money($net)];
                $totalExpense += $net;
            }
        }

        return [
            'revenues' => $revenues,
            'expenses' => $expenses,
            'total_revenue' => $this->money($totalRevenue),
            'total_expense' => $this->money($totalExpense),
            'net_income' => $this->money($totalRevenue - $totalExpense),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBalanceSheet(string $asOf): array
    {
        $movements = $this->totalsBetween(null, $asOf);

        $assets = [];
        $liabilities = [];
        $equity = [];
        $totalAssets = 0.0;
        $totalLiabilities = 0.0;
        $totalEquity = 0.0;
        $netIncome = 0.0;

        foreach (Account::query()->orderBy('code')->get() as $account) {
            $debit = (float) ($movements[$account->id]->debit_total ?? 0);
            $credit = (float) ($movements[$account->id]->credit_total ?? 0);

            if ($account->type === 'asset') {
                $net = $debit - $credit;

                if (abs($net) >= 0.005) {
                    $assets[] = ['name' => $account->name, 'amount' => $this->money($net)];
                    $totalAssets += $net;
                }

                continue;
            }

            if ($account->type === 'liability') {
                $net = $credit - $debit;

                if (abs($net) >= 0.005) {
                    $liabilities[] = ['name' => $account->name, 'amount' => $this->money($net)];
                    $totalLiabilities += $net;
                }

                continue;
            }

            if ($account->type === 'equity') {
                $net = $credit - $debit;

                if (abs($net) >= 0.005) {
                    $equity[] = ['name' => $account->name, 'amount' => $this->money($net)];
                    $totalEquity += $net;
                }

                continue;
            }

            if ($account->type === 'revenue') {
                $netIncome += $credit - $debit;
            } elseif ($account->type === 'expense') {
                $netIncome -= $debit - $credit;
            }
        }

        $equity[] = ['name' => 'Current Period Net Income', 'amount' => $this->money($netIncome)];
        $totalEquity += $netIncome;

        return [
            'as_of' => $asOf,
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'total_assets' => $this->money($totalAssets),
            'total_liabilities' => $this->money($totalLiabilities),
            'total_equity' => $this->money($totalEquity),
            'total_liabilities_and_equity' => $this->money($totalLiabilities + $totalEquity),
            'balanced' => abs($totalAssets - $totalLiabilities - $totalEquity) < 0.005,
        ];
    }

    /**
     * @param  array{account_id: ?string, member_id: ?string, start_date: ?string, end_date: ?string, limit: int}  $filters
     * @return list<array<string, mixed>>
     */
    private function buildLedger(array $filters): array
    {
        $query = LedgerLine::query()
            ->with(['account', 'journalEntry', 'member'])
            ->posted();

        if ($filters['account_id'] !== null) {
            $query->where('account_id', $filters['account_id']);
        }

        if ($filters['member_id'] !== null) {
            $query->where('member_id', $filters['member_id']);
        }

        if ($filters['start_date'] !== null || $filters['end_date'] !== null) {
            $query->whereHas('journalEntry', function ($journal) use ($filters): void {
                if ($filters['start_date'] !== null) {
                    $journal->whereDate('transaction_date', '>=', $filters['start_date']);
                }

                if ($filters['end_date'] !== null) {
                    $journal->whereDate('transaction_date', '<=', $filters['end_date']);
                }
            });
        }

        return array_values($query
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->limit(max(1, min($filters['limit'], 1000)))
            ->get()
            ->map(fn (LedgerLine $line): array => [
                'id' => $line->id,
                'recorded_at' => $line->recorded_at->toIso8601String(),
                'reference' => $line->journalEntry->reference,
                'description' => $line->journalEntry->description,
                'account' => [
                    'code' => $line->account->code,
                    'name' => $line->account->name,
                ],
                'member' => $line->member === null
                    ? null
                    : trim($line->member->first_name.' '.$line->member->last_name),
                'type' => $line->type,
                'amount' => $this->money((float) $line->amount),
                'balance_after' => $this->money((float) $line->balance_after),
                'currency' => $line->currency,
            ])
            ->all());
    }

    /**
     * @return Collection<string, object>
     */
    private function totalsBefore(string $date): Collection
    {
        /** @var Collection<string, object> $rows */
        $rows = LedgerLine::query()
            ->posted()
            ->whereHas('journalEntry', fn ($journal) => $journal->whereDate('transaction_date', '<', $date))
            ->select(
                'account_id',
                DB::raw("SUM(CASE WHEN type = 'debit' THEN amount ELSE 0 END) as debit_total"),
                DB::raw("SUM(CASE WHEN type = 'credit' THEN amount ELSE 0 END) as credit_total"),
            )
            ->groupBy('account_id')
            ->toBase()
            ->get()
            ->keyBy(fn (object $row): string => (string) $row->account_id);

        return $rows;
    }

    /**
     * @return Collection<string, object>
     */
    private function totalsBetween(?string $start, string $end): Collection
    {
        /** @var Collection<string, object> $rows */
        $rows = LedgerLine::query()
            ->posted()
            ->whereHas('journalEntry', function ($journal) use ($start, $end): void {
                $journal->whereDate('transaction_date', '<=', $end);

                if ($start !== null) {
                    $journal->whereDate('transaction_date', '>=', $start);
                }
            })
            ->select(
                'account_id',
                DB::raw("SUM(CASE WHEN type = 'debit' THEN amount ELSE 0 END) as debit_total"),
                DB::raw("SUM(CASE WHEN type = 'credit' THEN amount ELSE 0 END) as credit_total"),
            )
            ->groupBy('account_id')
            ->toBase()
            ->get()
            ->keyBy(fn (object $row): string => (string) $row->account_id);

        return $rows;
    }

    private function money(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }
}
