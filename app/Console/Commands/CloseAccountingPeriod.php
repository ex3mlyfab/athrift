<?php

namespace App\Console\Commands;

use App\Accounting\AccountMappingResolver;
use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\User;
use App\Services\ReconciliationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('athrift:accounting:close {period : Fiscal period name (Y-m) or ULID} {--user= : Admin user id recorded as the closer}')]
#[Description('Close a fiscal period after verifying drafts, balance and reconciliations')]
class CloseAccountingPeriod extends Command
{
    public function handle(
        ReconciliationService $reconciliation,
        LedgerService $ledger,
        AccountMappingResolver $mappings,
    ): int {
        $period = $this->resolvePeriod();

        if ($period === null) {
            $this->error('Fiscal period not found.');

            return self::FAILURE;
        }

        if ($period->status === 'closed') {
            $this->info('Period ['.$period->name.'] is already closed.');

            return self::SUCCESS;
        }

        if ($this->hasDrafts($period)) {
            $this->error('Draft journal entries exist in ['.$period->name.']. Post or discard them before closing.');

            return self::FAILURE;
        }

        [$debits, $credits] = $this->periodTotals($period);

        if ($debits !== $credits) {
            $this->error('Trial balance is unbalanced for ['.$period->name.']: debits '.$this->naira($debits).', credits '.$this->naira($credits).'.');

            return self::FAILURE;
        }

        $mismatches = $reconciliation->check(null, $period->ends_on);

        if ($mismatches !== []) {
            $this->table(
                ['Module', 'Subject', 'Expected', 'Actual', 'Difference'],
                array_map(fn (array $row): array => [
                    $row['module'],
                    $row['subject'],
                    $row['expected'],
                    $row['actual'],
                    $row['difference'],
                ], $mismatches),
            );

            $reconciliation->record($mismatches);

            $this->error('Reconciliation failed. Nothing was closed.');

            return self::FAILURE;
        }

        $actor = $this->actor();

        DB::transaction(function () use ($period, $actor, $ledger, $mappings): void {
            if ($period->ends_on->month === 12) {
                $this->postYearEndClosing($period, $actor, $ledger, $mappings);
            }

            $this->audit('accounting.period.closed', $period, $actor, ['status' => 'open'], ['status' => 'closed']);

            $period->update([
                'status' => 'closed',
                'closed_at' => now(),
                'closed_by' => $actor?->id,
            ]);

            $this->openNextPeriod($period);
        });

        $this->info('Period ['.$period->name.'] closed.');

        return self::SUCCESS;
    }

    private function resolvePeriod(): ?FiscalPeriod
    {
        $identifier = (string) $this->argument('period');

        return FiscalPeriod::query()->where('name', $identifier)->first()
            ?? FiscalPeriod::find($identifier);
    }

    private function actor(): ?User
    {
        $id = $this->option('user');

        return $id === null ? null : User::find($id);
    }

    private function hasDrafts(FiscalPeriod $period): bool
    {
        return JournalEntry::query()
            ->where('status', 'draft')
            ->where(function ($query) use ($period): void {
                $query->where('fiscal_period_id', $period->id)
                    ->orWhere(function ($dates) use ($period): void {
                        $dates->whereDate('transaction_date', '>=', $period->starts_on)
                            ->whereDate('transaction_date', '<=', $period->ends_on);
                    });
            })
            ->exists();
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function periodTotals(FiscalPeriod $period): array
    {
        $totals = LedgerLine::query()
            ->posted()
            ->whereHas('journalEntry', fn ($journal) => $journal
                ->whereDate('transaction_date', '>=', $period->starts_on)
                ->whereDate('transaction_date', '<=', $period->ends_on))
            ->selectRaw('type, SUM(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return [
            (int) round((float) ($totals['debit'] ?? 0) * 100),
            (int) round((float) ($totals['credit'] ?? 0) * 100),
        ];
    }

    private function postYearEndClosing(
        FiscalPeriod $period,
        ?User $actor,
        LedgerService $ledger,
        AccountMappingResolver $mappings,
    ): void {
        /** @var list<JournalLine> $lines */
        $lines = [];
        $netKobo = 0;

        foreach (Account::query()->whereIn('type', ['revenue', 'expense'])->orderBy('code')->get() as $account) {
            [$debitKobo, $creditKobo] = $this->accountTotals($account, $period);

            if ($account->type === 'revenue') {
                $amountKobo = $creditKobo - $debitKobo;

                if ($amountKobo > 0) {
                    $lines[] = JournalLine::debit($mappings->purposeForAccount($account->id), $this->naira($amountKobo), memo: 'Year-end close');
                    $netKobo += $amountKobo;
                }

                continue;
            }

            $amountKobo = $debitKobo - $creditKobo;

            if ($amountKobo > 0) {
                $lines[] = JournalLine::credit($mappings->purposeForAccount($account->id), $this->naira($amountKobo), memo: 'Year-end close');
                $netKobo -= $amountKobo;
            }
        }

        if ($netKobo > 0) {
            $lines[] = JournalLine::credit('equity.retained', $this->naira($netKobo), memo: 'Year-end profit');
        } elseif ($netKobo < 0) {
            $lines[] = JournalLine::debit('equity.retained', $this->naira(-$netKobo), memo: 'Year-end loss');
        }

        if (count($lines) < 2) {
            return;
        }

        $ledger->post(new JournalPayload(
            date: $period->ends_on,
            memo: 'Year-end closing for '.$period->name,
            lines: $lines,
            idempotencyKey: 'year_end.close:'.$period->id,
            fiscalPeriodId: $period->id,
            actorId: $actor?->id,
        ));
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function accountTotals(Account $account, FiscalPeriod $period): array
    {
        /** @var object{debit_total: string|null, credit_total: string|null}|null $totals */
        $totals = LedgerLine::query()
            ->posted()
            ->where('account_id', $account->id)
            ->whereHas('journalEntry', fn ($journal) => $journal->whereDate('transaction_date', '<=', $period->ends_on))
            ->selectRaw("SUM(CASE WHEN type = 'debit' THEN amount ELSE 0 END) as debit_total, SUM(CASE WHEN type = 'credit' THEN amount ELSE 0 END) as credit_total")
            ->first();

        return [
            (int) round((float) ($totals->debit_total ?? 0) * 100),
            (int) round((float) ($totals->credit_total ?? 0) * 100),
        ];
    }

    private function openNextPeriod(FiscalPeriod $period): void
    {
        $start = $period->ends_on->copy()->addDay()->startOfMonth();
        $name = $start->format('Y-m');

        if (FiscalPeriod::where('name', $name)->exists()) {
            return;
        }

        FiscalPeriod::create([
            'name' => $name,
            'starts_on' => $start,
            'ends_on' => $start->copy()->endOfMonth(),
            'status' => 'open',
        ]);
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function audit(string $action, FiscalPeriod $period, ?User $actor, array $old, array $new): void
    {
        ActivityLog::create([
            'actor_id' => $actor?->id,
            'actor_type' => $actor === null ? 'system' : 'admin',
            'action' => $action,
            'subject_type' => $period->getMorphClass(),
            'subject_id' => $period->id,
            'old_values' => $old,
            'new_values' => $new,
            'metadata' => ['command' => 'athrift:accounting:close'],
            'occurred_at' => now(),
        ]);
    }

    private function naira(int $kobo): string
    {
        return number_format($kobo / 100, 2, '.', '');
    }
}
