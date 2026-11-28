<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\MemberFine;
use App\Models\SavingsContribution;
use App\Models\User;
use App\Models\UserSavingsAccount;
use Athrift\Shared\Domain\Money;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Records member fines collected immediately from cash or savings.
 */
class FineService
{
    public function __construct(private readonly EquityService $equity) {}

    public function record(User $member, float $amount, string $reason, string $channel, User $admin): MemberFine
    {
        $reason = trim($reason);

        if (! $member->isMember()) {
            throw new DomainException('Fines can only be recorded against members.');
        }

        if ($amount <= 0) {
            throw new DomainException('The fine amount must be greater than zero.');
        }

        if ($reason === '') {
            throw new DomainException('A reason is required for the fine.');
        }

        if (! in_array($channel, [MemberFine::CHANNEL_CASH, MemberFine::CHANNEL_SAVINGS], true)) {
            throw new DomainException('Choose how the fine was collected: cash or savings.');
        }

        $amountKobo = Money::ofNaira($amount)->amountInKobo;

        return DB::transaction(function () use ($member, $amountKobo, $reason, $channel, $admin): MemberFine {
            $fine = MemberFine::create([
                'user_id' => $member->id,
                'reference' => 'FIN-'.Str::ulid(),
                'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                'reason' => $reason,
                'collected_via' => $channel,
                'status' => MemberFine::STATUS_RECORDED,
                'charged_by_id' => $admin->id,
            ]);

            if ($channel === MemberFine::CHANNEL_SAVINGS) {
                $account = $this->debitSavings($member, $amountKobo, $fine);

                $entry = $this->equity->collectFineFromSavings(
                    $member->id,
                    $amountKobo / 100,
                    $fine->reference,
                    'fine.savings:'.$fine->id,
                );

                $fine->update([
                    'journal_entry_id' => $entry->id,
                    'savings_account_id' => $account->id,
                ]);
            } else {
                $entry = $this->equity->chargeFine(
                    $member->id,
                    $amountKobo / 100,
                    $fine->reference,
                    collected: true,
                );

                $fine->update(['journal_entry_id' => $entry->id]);
            }

            ActivityLog::create([
                'actor_id' => $admin->id,
                'actor_type' => 'admin',
                'action' => 'equity.fine.recorded',
                'subject_type' => MemberFine::class,
                'subject_id' => $fine->id,
                'new_values' => [
                    'member_id' => $member->id,
                    'amount' => $fine->amount,
                    'reason' => $reason,
                    'collected_via' => $channel,
                ],
                'occurred_at' => now(),
            ]);

            return $fine->fresh(['user', 'journalEntry', 'savingsAccount']);
        });
    }

    /**
     * Deduct the fine from the member's healthiest active savings account and
     * record a fee contribution so the member statement explains the debit.
     */
    private function debitSavings(User $member, int $amountKobo, MemberFine $fine): UserSavingsAccount
    {
        $amount = $amountKobo / 100;

        $account = UserSavingsAccount::query()
            ->where('user_id', $member->id)
            ->where('status', 'active')
            ->where('balance', '>=', $amount)
            ->orderByDesc('balance')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if ($account === null) {
            throw new DomainException('This member has no active savings account with enough balance to collect the fine.');
        }

        SavingsContribution::create([
            'user_savings_account_id' => $account->id,
            'amount' => -$amount,
            'type' => 'fee',
            'status' => 'completed',
            'reference' => 'FINE-'.strtoupper(Str::random(8)),
            'idempotency_key' => 'fine.savings:'.$fine->id,
            'declared_at' => now(),
            'confirmed_at' => now(),
        ]);

        $account->update(['balance' => (float) $account->balance - $amount]);

        return $account;
    }
}
