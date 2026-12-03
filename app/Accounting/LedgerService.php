<?php

namespace App\Accounting;

use App\Accounting\Exceptions\ClosedPeriodException;
use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Accounting\Exceptions\UnbalancedJournalException;
use App\Models\Account;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * The only writer of journal entries and ledger lines.
 *
 * Every posting is balanced, carries an idempotency key, lands in an open
 * fiscal period, and computes running account balances inside one transaction.
 */
final class LedgerService
{
    public function __construct(
        private readonly AccountMappingResolver $mappings
    ) {}

    public function post(JournalPayload $payload): JournalEntry
    {
        $this->assertBalanced($payload->lines);

        $attempt = 0;

        while (true) {
            try {
                $entry = DB::transaction(fn (): JournalEntry => $this->write($payload));
                ReportCache::invalidate();

                return $entry;
            } catch (UniqueConstraintViolationException $exception) {
                if (++$attempt >= 3) {
                    throw $exception;
                }
            }
        }
    }

    public function reverse(JournalEntry $entry, string $reason, ?User $actor = null): JournalEntry
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A reversal reason is required.');
        }

        $reversal = DB::transaction(function () use ($entry, $reason, $actor): JournalEntry {
            $original = JournalEntry::whereKey($entry->getKey())->lockForUpdate()->firstOrFail();

            if ($original->status !== 'posted') {
                throw new RuntimeException('Only posted journal entries can be reversed.');
            }

            if ($original->reversals()->exists()) {
                throw new RuntimeException('This journal entry has already been reversed.');
            }

            $lines = array_values($original->lines->map(fn (LedgerLine $line): JournalLine => new JournalLine(
                purpose: $this->mappings->purposeForAccount($line->account_id),
                type: $line->type === 'debit' ? 'credit' : 'debit',
                amount: (string) $line->amount,
                memberId: $line->member_id,
                memo: $line->memo,
                supplierId: $line->supplier_id,
            ))->all());

            $reversal = $this->write(new JournalPayload(
                date: now(),
                memo: 'Reversal of '.$original->reference.': '.$reason,
                lines: $lines,
                idempotencyKey: 'reversal:'.$original->id,
                source: $original->source,
                actorId: $actor?->id,
            ), $original, 'REV', $reason);

            $original->update(['status' => 'reversed']);

            return $reversal;
        });

        ReportCache::invalidate();

        return $reversal;
    }

    public function balance(string $purpose, ?CarbonInterface $asOf = null): string
    {
        $account = $this->mappings->resolve($purpose);

        $debits = $this->sumPosted($account, 'debit', null, $asOf);
        $credits = $this->sumPosted($account, 'credit', null, $asOf);

        return $this->asDecimal($account, $debits, $credits);
    }

    public function memberBalance(string $memberId, string $purpose): string
    {
        $account = $this->mappings->resolve($purpose);

        $debits = $this->sumPosted($account, 'debit', $memberId, null);
        $credits = $this->sumPosted($account, 'credit', $memberId, null);

        return $this->asDecimal($account, $debits, $credits);
    }

    public function supplierBalanceKobo(string $supplierId, string $purpose): int
    {
        $account = $this->mappings->resolve($purpose);

        $debits = $this->sumPosted($account, 'debit', null, null, $supplierId);
        $credits = $this->sumPosted($account, 'credit', null, null, $supplierId);

        return $account->normal_balance === 'debit' ? $debits - $credits : $credits - $debits;
    }

    public function supplierBalance(string $supplierId, string $purpose): string
    {
        return number_format($this->supplierBalanceKobo($supplierId, $purpose) / 100, 2, '.', '');
    }

    private function write(
        JournalPayload $payload,
        ?JournalEntry $reversalOf = null,
        string $referencePrefix = 'JE',
        ?string $reversalReason = null,
    ): JournalEntry {
        $payloadHash = $this->payloadHash($payload);
        $existing = JournalEntry::where('idempotency_key', $payload->idempotencyKey)->first();

        if ($existing !== null) {
            if ($existing->payload_hash !== null && ! hash_equals($existing->payload_hash, $payloadHash)) {
                throw new IdempotencyConflictException('The idempotency key was already used for a different journal payload.');
            }

            return $existing;
        }

        $period = $this->resolvePeriod($payload);

        /** @var array<string, Account> $accountByPurpose */
        $accountByPurpose = [];
        foreach ($payload->lines as $line) {
            $accountByPurpose[$line->purpose] = $this->mappings->resolve($line->purpose);
        }

        // Lock accounts in a stable order so concurrent postings cannot deadlock.
        $accountsById = collect($accountByPurpose)->unique('id')->sortBy('id');

        $locked = [];
        foreach ($accountsById as $account) {
            $locked[$account->id] = Account::whereKey($account->id)->lockForUpdate()->firstOrFail();
        }

        $running = [];
        $prepared = [];

        foreach ($payload->lines as $line) {
            $account = $locked[$accountByPurpose[$line->purpose]->id];
            $prior = $running[$account->id] ?? $this->lastBalanceInKobo($account);
            $running[$account->id] = $prior + $this->signedDelta($account, $line);

            $prepared[] = [
                'account_id' => $account->id,
                'member_id' => $line->memberId,
                'supplier_id' => $line->supplierId,
                'type' => $line->type,
                'amount' => $line->amount(),
                'currency' => 'NGN',
                'memo' => $line->memo,
                'reference_type' => $payload->source?->getMorphClass(),
                'reference_id' => $payload->source?->getKey(),
                'balance_after' => number_format($running[$account->id] / 100, 4, '.', ''),
                'recorded_at' => now(),
            ];
        }

        $journal = JournalEntry::create([
            'reference' => $payload->reference ?? $this->nextReference($payload->date, $referencePrefix),
            'description' => $payload->memo,
            'transaction_date' => $payload->date->toDateString(),
            'status' => 'posted',
            'created_by' => $payload->actorId,
            'posted_by' => $payload->actorId,
            'posted_at' => now(),
            'idempotency_key' => $payload->idempotencyKey,
            'payload_hash' => $payloadHash,
            'fiscal_period_id' => $period->id,
            'reversal_of_id' => $reversalOf?->id,
            'reversal_reason' => $reversalReason,
            'source_type' => $payload->source?->getMorphClass(),
            'source_id' => $payload->source?->getKey(),
        ]);

        $journal->lines()->createMany($prepared);

        return $journal;
    }

    private function resolvePeriod(JournalPayload $payload): FiscalPeriod
    {
        $date = $payload->date->toDateString();

        if ($payload->fiscalPeriodId !== null) {
            $period = FiscalPeriod::find($payload->fiscalPeriodId);

            if ($period === null || ! $period->contains($payload->date)) {
                throw new ClosedPeriodException("The fiscal period does not contain [$date].");
            }

            if ($period->status !== 'open') {
                throw new ClosedPeriodException("The fiscal period [{$period->name}] is closed.");
            }

            return $period;
        }

        $period = FiscalPeriod::query()
            ->open()
            ->where('starts_on', '<=', $date)
            ->where('ends_on', '>=', $date)
            ->first();

        if ($period === null) {
            throw new ClosedPeriodException("No open fiscal period covers [$date].");
        }

        return $period;
    }

    /**
     * @param  list<JournalLine>  $lines
     */
    private function assertBalanced(array $lines): void
    {
        $debits = 0;
        $credits = 0;

        foreach ($lines as $line) {
            if ($line->type === 'debit') {
                $debits += $line->kobo;
            } else {
                $credits += $line->kobo;
            }
        }

        if ($debits !== $credits || $debits === 0) {
            throw new UnbalancedJournalException(
                'Journal entry must balance: debits '.number_format($debits / 100, 2).', credits '.number_format($credits / 100, 2).'.'
            );
        }
    }

    private function signedDelta(Account $account, JournalLine $line): int
    {
        $increases = ($line->type === 'debit' && $account->normal_balance === 'debit')
            || ($line->type === 'credit' && $account->normal_balance === 'credit');

        return $increases ? $line->kobo : -$line->kobo;
    }

    private function lastBalanceInKobo(Account $account): int
    {
        $last = LedgerLine::query()
            ->where('account_id', $account->id)
            ->whereHas('journalEntry', fn (Builder $journal) => $journal->whereIn('status', JournalEntry::LEDGER_STATUSES))
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();

        return $last === null ? 0 : JournalLine::toKobo((string) $last->balance_after);
    }

    private function sumPosted(Account $account, string $type, ?string $memberId, ?CarbonInterface $asOf, ?string $supplierId = null): int
    {
        $query = LedgerLine::query()
            ->where('account_id', $account->id)
            ->where('type', $type)
            ->whereHas('journalEntry', function (Builder $journal) use ($asOf): void {
                $journal->whereIn('status', JournalEntry::LEDGER_STATUSES);

                if ($asOf !== null) {
                    $journal->whereDate('transaction_date', '<=', $asOf->toDateString());
                }
            });

        if ($memberId !== null) {
            $query->where('member_id', $memberId);
        }

        if ($supplierId !== null) {
            $query->where('supplier_id', $supplierId);
        }

        return JournalLine::toKobo((string) $query->sum('amount'));
    }

    private function payloadHash(JournalPayload $payload): string
    {
        $canonical = [
            'date' => $payload->date->toDateString(),
            'memo' => $payload->memo,
            'reference' => $payload->reference,
            'source' => $payload->source === null ? null : [
                'type' => $payload->source->getMorphClass(),
                'id' => $payload->source->getKey(),
            ],
            'lines' => array_map(fn (JournalLine $line): array => [
                'purpose' => $line->purpose,
                'type' => $line->type,
                'kobo' => $line->kobo,
                'member_id' => $line->memberId,
                'supplier_id' => $line->supplierId,
                'memo' => $line->memo,
            ], $payload->lines),
        ];

        return hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
    }

    private function asDecimal(Account $account, int $debits, int $credits): string
    {
        $kobo = $account->normal_balance === 'debit' ? $debits - $credits : $credits - $debits;

        return number_format($kobo / 100, 2, '.', '');
    }

    private function nextReference(CarbonInterface $date, string $prefix): string
    {
        $stem = $prefix.'-'.$date->format('Ym').'-';
        $last = JournalEntry::where('reference', 'like', $stem.'%')->orderByDesc('reference')->value('reference');
        $sequence = $last === null ? 1 : ((int) substr($last, strlen($stem))) + 1;

        return $stem.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
    }
}
