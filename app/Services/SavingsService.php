<?php

declare(strict_types=1);

namespace App\Services;

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\ActivityLog;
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

    public const DEPOSIT_CHANNELS = ['bank_transfer', 'cash_deposit', 'pos'];

    public function __construct(
        private readonly LedgerService $ledger
    ) {}

    /**
     * Member-declared deposit. Money only moves once finance confirms it.
     */
    public function declareDeposit(
        UserSavingsAccount $account,
        float $amount,
        string $channel = 'bank_transfer',
        ?string $externalReference = null,
        ?string $idempotencyKey = null,
        ?string $actorId = null
    ): SavingsContribution {
        if ($amount <= 0) {
            throw new DomainException('The deposit amount must be greater than zero.');
        }

        if (! in_array($channel, self::DEPOSIT_CHANNELS, true)) {
            throw new DomainException('Choose a valid deposit channel.');
        }

        return DB::transaction(function () use ($account, $amount, $channel, $externalReference, $idempotencyKey, $actorId): SavingsContribution {
            $locked = $this->lockAccount($account);

            $existing = $this->findByIdempotencyKey($locked, $idempotencyKey);
            if ($existing !== null) {
                return $existing;
            }

            $contribution = SavingsContribution::create([
                'user_savings_account_id' => $locked->id,
                'amount' => $amount,
                'type' => 'deposit',
                'channel' => $channel,
                'status' => 'pending',
                'reference' => 'DEP-'.strtoupper(Str::random(8)),
                'external_reference' => $externalReference,
                'idempotency_key' => $idempotencyKey,
                'declared_at' => now(),
            ]);

            $this->logAction('savings.deposit.declared', $contribution, $actorId, 'member', [
                'amount' => $amount,
                'channel' => $channel,
                'external_reference' => $externalReference,
            ]);

            return $contribution;
        });
    }

    /**
     * Finance confirms a declared deposit: credits the balance once and posts
     * the journal. Re-confirming a completed contribution returns it unchanged.
     */
    public function confirmDeposit(
        SavingsContribution $contribution,
        int|string|null $actorId = null
    ): SavingsContribution {
        return DB::transaction(function () use ($contribution, $actorId): SavingsContribution {
            $locked = SavingsContribution::whereKey($contribution->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === 'completed') {
                return $locked;
            }

            if ($locked->status !== 'pending') {
                throw new DomainException('Only pending deposits can be confirmed.');
            }

            $amount = (float) $locked->amount;

            if ($amount <= 0) {
                throw new DomainException('The deposit amount must be greater than zero.');
            }

            $account = $this->lockAccount($locked->userSavingsAccount);

            $this->assertCreditable($account);

            $account->update(['balance' => (float) $account->balance + $amount]);

            $this->postJournal($account, $locked, 'deposit', $actorId === null ? null : (string) $actorId);

            $locked->update([
                'status' => 'completed',
                'confirmed_at' => now(),
                'confirmed_by_id' => $actorId,
                'failure_reason' => null,
            ]);

            $this->logAction('savings.deposit.confirmed', $locked, $actorId === null ? null : (string) $actorId, 'admin', [
                'amount' => $amount,
            ]);

            return $locked;
        });
    }

    /**
     * Finance rejects a declared deposit: the money never existed in the ledger.
     */
    public function rejectDeposit(
        SavingsContribution $contribution,
        string $reason,
        int|string|null $actorId = null
    ): SavingsContribution {
        if (trim($reason) === '') {
            throw new DomainException('A rejection reason is required.');
        }

        return DB::transaction(function () use ($contribution, $reason, $actorId): SavingsContribution {
            $locked = SavingsContribution::whereKey($contribution->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === 'failed') {
                return $locked;
            }

            if ($locked->status !== 'pending') {
                throw new DomainException('Only pending deposits can be rejected.');
            }

            $locked->update([
                'status' => 'failed',
                'failure_reason' => $reason,
            ]);

            $this->logAction('savings.deposit.rejected', $locked, $actorId === null ? null : (string) $actorId, 'admin', [
                'reason' => $reason,
            ]);

            return $locked;
        });
    }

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

            $this->assertCreditable($locked);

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

            $this->assertCreditable($locked);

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
            $this->assertCreditable($lockedTo);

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
        if (! in_array($account->status, ['active', 'matured'], true)) {
            throw new DomainException('This savings account is closed.');
        }

        if ($account->maturity_date !== null && $account->maturity_date->isFuture()) {
            throw new DomainException('This account has not yet matured.');
        }

        $minimumBalance = (float) $account->savingsPlan->minimum_balance;

        if ((float) $account->balance - $amount < $minimumBalance) {
            throw new DomainException('Insufficient available balance for this withdrawal.');
        }
    }

    private function assertCreditable(UserSavingsAccount $account): void
    {
        if ($account->status !== 'active') {
            throw new DomainException('This savings account is not open for new credits.');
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
            'declared_at' => now(),
            'confirmed_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $newValues
     */
    private function logAction(
        string $action,
        SavingsContribution $contribution,
        ?string $actorId,
        string $actorType,
        array $newValues
    ): void {
        ActivityLog::create([
            'actor_id' => $actorId,
            'actor_type' => $actorType,
            'action' => $action,
            'subject_type' => SavingsContribution::class,
            'subject_id' => $contribution->id,
            'new_values' => $newValues === [] ? null : $newValues,
            'metadata' => app()->bound('audit.context') ? app('audit.context') : null,
            'occurred_at' => now(),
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
