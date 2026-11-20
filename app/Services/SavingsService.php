<?php

declare(strict_types=1);

namespace App\Services;

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\SavingsContribution;
use App\Models\UserSavingsAccount;
use Athrift\Shared\Domain\Money;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Savings money movements.
 *
 * Every balance change happens inside a transaction that locks the account row,
 * is deduplicated by an optional per-account idempotency key, and posts a
 * balanced journal entry before committing.
 */
class SavingsService
{
    private const DEPOSIT_EVENTS = ['deposit', 'recurring_debit'];

    public function __construct(
        private readonly LedgerService $ledger
    ) {}

    public function deposit(
        UserSavingsAccount $account,
        float $amount,
        ?string $idempotencyKey = null,
        ?string $actorId = null,
        string $event = 'deposit'
    ): SavingsContribution {
        if (! in_array($event, self::DEPOSIT_EVENTS, true)) {
            throw new InvalidArgumentException("Unknown savings deposit event [$event].");
        }

        if ($amount <= 0) {
            throw new DomainException('The deposit amount must be greater than zero.');
        }

        return DB::transaction(function () use ($account, $amount, $idempotencyKey, $actorId, $event) {
            $locked = $this->lockAccount($account);

            $existing = $this->findByIdempotencyKey($locked, $idempotencyKey);
            if ($existing !== null) {
                return $existing;
            }

            $contribution = $this->recordContribution($locked, 'deposit', $amount, $idempotencyKey, 'DEP');

            $locked->update(['balance' => (float) $locked->balance + $amount]);

            $this->postJournal($locked, $contribution, $event, $actorId);

            return $contribution;
        });
    }

    public function withdraw(
        UserSavingsAccount $account,
        float $amount,
        ?string $idempotencyKey = null,
        ?string $actorId = null
    ): SavingsContribution {
        if ($amount <= 0) {
            throw new DomainException('The withdrawal amount must be greater than zero.');
        }

        return DB::transaction(function () use ($account, $amount, $idempotencyKey, $actorId) {
            $locked = $this->lockAccount($account);

            $existing = $this->findByIdempotencyKey($locked, $idempotencyKey);
            if ($existing !== null) {
                return $existing;
            }

            $this->assertWithdrawable($locked, $amount);

            $contribution = $this->recordContribution($locked, 'withdrawal', -$amount, $idempotencyKey, 'WD');

            $locked->update(['balance' => (float) $locked->balance - $amount]);

            $this->postJournal($locked, $contribution, 'withdrawal', $actorId);

            return $contribution;
        });
    }

    /**
     * Credit interest earned on a savings account.
     */
    public function creditInterest(
        UserSavingsAccount $account,
        float $amount,
        ?string $idempotencyKey = null,
        ?string $actorId = null
    ): SavingsContribution {
        if ($amount <= 0) {
            throw new DomainException('The interest amount must be greater than zero.');
        }

        return DB::transaction(function () use ($account, $amount, $idempotencyKey, $actorId) {
            $locked = $this->lockAccount($account);

            $existing = $this->findByIdempotencyKey($locked, $idempotencyKey);
            if ($existing !== null) {
                return $existing;
            }

            $contribution = $this->recordContribution($locked, 'interest', $amount, $idempotencyKey, 'INT');

            $locked->update(['balance' => (float) $locked->balance + $amount]);

            $this->postJournal($locked, $contribution, 'interest_credit', $actorId);

            return $contribution;
        });
    }

    /**
     * Move savings between two accounts without money leaving the society.
     */
    public function transferInternal(
        UserSavingsAccount $from,
        UserSavingsAccount $to,
        float $amount,
        ?string $idempotencyKey = null,
        ?string $actorId = null
    ): SavingsContribution {
        if ($amount <= 0) {
            throw new DomainException('The transfer amount must be greater than zero.');
        }

        if ($from->is($to)) {
            throw new DomainException('Choose two different savings accounts for a transfer.');
        }

        return DB::transaction(function () use ($from, $to, $amount, $idempotencyKey, $actorId) {
            [$lockedFrom, $lockedTo] = $this->lockAccounts($from, $to);

            $existing = $this->findByIdempotencyKey($lockedFrom, $idempotencyKey);
            if ($existing !== null) {
                return $existing;
            }

            $this->assertWithdrawable($lockedFrom, $amount);

            $out = $this->recordContribution($lockedFrom, 'withdrawal', -$amount, $idempotencyKey, 'TRFOUT');
            $this->recordContribution($lockedTo, 'deposit', $amount, null, 'TRFIN');

            $lockedFrom->update(['balance' => (float) $lockedFrom->balance - $amount]);
            $lockedTo->update(['balance' => (float) $lockedTo->balance + $amount]);

            $this->postTransferJournal($lockedFrom, $lockedTo, $out, $amount, $actorId);

            return $out;
        });
    }

    /**
     * Ledger balance held for a member across all their savings accounts.
     */
    public function memberLedgerBalance(string $memberId): string
    {
        return $this->ledger->memberBalance($memberId, 'savings.control');
    }

    private function lockAccount(UserSavingsAccount $account): UserSavingsAccount
    {
        return UserSavingsAccount::whereKey($account->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * Lock both accounts in a stable order so concurrent transfers cannot deadlock.
     *
     * @return array{0: UserSavingsAccount, 1: UserSavingsAccount}
     */
    private function lockAccounts(UserSavingsAccount $from, UserSavingsAccount $to): array
    {
        $locked = [];

        foreach (collect([$from, $to])->sortBy('id')->values() as $account) {
            $locked[$account->id] = $this->lockAccount($account);
        }

        return [$locked[$from->id], $locked[$to->id]];
    }

    private function findByIdempotencyKey(UserSavingsAccount $account, ?string $idempotencyKey): ?SavingsContribution
    {
        if ($idempotencyKey === null) {
            return null;
        }

        return SavingsContribution::where('user_savings_account_id', $account->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }

    private function assertWithdrawable(UserSavingsAccount $account, float $amount): void
    {
        if ($account->maturity_date !== null && $account->maturity_date->isFuture()) {
            throw new DomainException('This account has not yet matured.');
        }

        $minimumBalance = (float) ($account->savingsPlan?->minimum_balance ?? 0);

        if ((float) $account->balance - $amount < $minimumBalance) {
            throw new DomainException('Insufficient available balance for this withdrawal.');
        }
    }

    private function recordContribution(
        UserSavingsAccount $account,
        string $type,
        float $amount,
        ?string $idempotencyKey,
        string $referencePrefix
    ): SavingsContribution {
        return SavingsContribution::create([
            'user_savings_account_id' => $account->id,
            'amount' => $amount,
            'type' => $type,
            'status' => 'completed',
            'reference' => $referencePrefix.'-'.strtoupper(Str::random(8)),
            'idempotency_key' => $idempotencyKey,
        ]);
    }

    private function postJournal(
        UserSavingsAccount $account,
        SavingsContribution $contribution,
        string $event,
        ?string $actorId
    ): void {
        $amount = Money::ofNaira(abs((float) $contribution->amount))->toDecimal();
        $memberId = $account->user_id;
        $memberName = $account->user->name;

        [$memo, $lines] = match ($event) {
            'withdrawal' => [
                'Savings withdrawal for '.$memberName,
                [
                    JournalLine::debit('savings.control', $amount, $memberId, 'Savings withdrawal'),
                    JournalLine::credit('cash.bank', $amount, null, 'Savings withdrawal'),
                ],
            ],
            'interest_credit' => [
                'Savings interest for '.$memberName,
                [
                    JournalLine::debit('expense.interest', $amount, null, 'Savings interest'),
                    JournalLine::credit('savings.control', $amount, $memberId, 'Savings interest'),
                ],
            ],
            'recurring_debit' => [
                'Recurring savings debit for '.$memberName,
                [
                    JournalLine::debit('cash.bank', $amount, null, 'Recurring savings debit'),
                    JournalLine::credit('savings.control', $amount, $memberId, 'Recurring savings debit'),
                ],
            ],
            default => [
                'Savings deposit for '.$memberName,
                [
                    JournalLine::debit('cash.bank', $amount, null, 'Savings deposit'),
                    JournalLine::credit('savings.control', $amount, $memberId, 'Savings deposit'),
                ],
            ],
        };

        $this->ledger->post(new JournalPayload(
            date: now(),
            memo: $memo,
            lines: $lines,
            idempotencyKey: 'savings.'.$event.':'.$contribution->id,
            source: $contribution,
            actorId: $actorId,
        ));
    }

    private function postTransferJournal(
        UserSavingsAccount $from,
        UserSavingsAccount $to,
        SavingsContribution $contribution,
        float $amount,
        ?string $actorId
    ): void {
        $money = Money::ofNaira($amount)->toDecimal();

        $this->ledger->post(new JournalPayload(
            date: now(),
            memo: 'Internal savings transfer from '.$from->user->name.' to '.$to->user->name,
            lines: [
                JournalLine::debit('savings.control', $money, $from->user_id, 'Transfer to savings'),
                JournalLine::credit('savings.control', $money, $to->user_id, 'Transfer from savings'),
            ],
            idempotencyKey: 'savings.transfer_internal:'.$contribution->id,
            source: $contribution,
            actorId: $actorId,
        ));
    }
}
