<?php

declare(strict_types=1);

namespace App\Services;

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\ActivityLog;
use App\Models\CooperativeSetting;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\MembershipExitRequest;
use App\Models\SavingsContribution;
use App\Models\User;
use App\Models\UserSavingsAccount;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Membership exit: the only path by which a member withdraws their savings.
 *
 * A member applies; finance approves. Approval closes every open savings
 * account, deducts the configured exit fee, refunds share capital, and moves
 * the net payout to `payable.members`, marking the member as exited. A separate
 * payout confirmation posts the cash movement once finance has transferred the
 * money to the member's bank account.
 */
class MembershipExitService
{
    public const FEE_SETTING_KEY = 'savings.withdrawal_fee_percentage';

    /** Any loan outside these statuses means repayments are still expected. */
    private const TERMINAL_LOAN_STATUSES = ['completed', 'rejected'];

    public function __construct(
        private readonly LedgerService $ledger,
        private readonly ShareService $shares,
    ) {}

    /**
     * The configured fee percentage, clamped to a sane 0–100 range.
     */
    public function feePercentage(): float
    {
        $value = CooperativeSetting::where('key', self::FEE_SETTING_KEY)->value('value');

        if (! is_numeric($value)) {
            return 0.0;
        }

        return min(100.0, max(0.0, (float) $value));
    }

    /**
     * Loans that still carry an obligation, including unapproved applications.
     *
     * @return Collection<int, Loan>
     */
    public function outstandingLoans(User $member): Collection
    {
        return $member->loans()
            ->whereNotIn('status', self::TERMINAL_LOAN_STATUSES)
            ->orderBy('created_at')
            ->get();
    }

    public function pendingRequestFor(User $member): ?MembershipExitRequest
    {
        return MembershipExitRequest::where('user_id', $member->id)
            ->where('status', 'pending')
            ->latest('created_at')
            ->first();
    }

    /**
     * Everything the portal needs to preview an exit before applying.
     *
     * @return array{
     *     accounts: list<array{id: string, name: string, balance: float, fee: float, payout: float}>,
     *     total_savings: float,
     *     fee_percentage: float,
     *     fee_amount: float,
     *     net_payout: float,
     *     share_quantity: int,
     *     share_refund: float,
     *     total_payout: float,
     *     pending_request: MembershipExitRequest|null,
     *     blocking_loans: Collection<int, Loan>
     * }
     */
    public function preview(User $member): array
    {
        $percentage = $this->feePercentage();
        $rows = $this->allocate($this->openAccounts($member), $percentage);

        $totalKobo = array_sum(array_column($rows, 'balance_kobo'));
        $feeKobo = array_sum(array_column($rows, 'fee_kobo'));
        $refundable = $this->shares->refundable($member);
        $shareKobo = $refundable['kobo'];

        return [
            'accounts' => array_map(static fn (array $row): array => [
                'id' => $row['account']->id,
                'name' => $row['account']->savingsPlan->name,
                'balance' => $row['balance_kobo'] / 100,
                'fee' => $row['fee_kobo'] / 100,
                'payout' => $row['net_kobo'] / 100,
            ], $rows),
            'total_savings' => $totalKobo / 100,
            'fee_percentage' => $percentage,
            'fee_amount' => $feeKobo / 100,
            'net_payout' => ($totalKobo - $feeKobo) / 100,
            'share_quantity' => $refundable['shares'],
            'share_refund' => $shareKobo / 100,
            'total_payout' => ($totalKobo - $feeKobo + $shareKobo) / 100,
            'pending_request' => $this->pendingRequestFor($member),
            'blocking_loans' => $this->outstandingLoans($member),
        ];
    }

    /**
     * @param  array{bank_name: string, account_name: string, account_number: string}  $payout
     */
    public function submit(User $member, array $payout, ?string $reason = null): MembershipExitRequest
    {
        return DB::transaction(function () use ($member, $payout, $reason): MembershipExitRequest {
            // Serialise submissions so two clicks cannot create two requests.
            $lockedMember = User::whereKey($member->getKey())->lockForUpdate()->firstOrFail();

            $this->assertEligible($lockedMember);

            $percentage = $this->feePercentage();
            $rows = $this->allocate($this->openAccounts($lockedMember), $percentage);

            $totalKobo = array_sum(array_column($rows, 'balance_kobo'));
            $feeKobo = array_sum(array_column($rows, 'fee_kobo'));
            $refundable = $this->shares->refundable($lockedMember);
            $shareKobo = $refundable['kobo'];

            if ($totalKobo <= 0 && $shareKobo <= 0) {
                throw new DomainException('You have no savings balance or share capital to withdraw.');
            }

            $request = MembershipExitRequest::create([
                'user_id' => $lockedMember->id,
                'status' => 'pending',
                'reason' => $reason,
                'payout_bank_name' => $payout['bank_name'],
                'payout_account_name' => $payout['account_name'],
                'payout_account_number' => $payout['account_number'],
                'total_savings' => $totalKobo / 100,
                'fee_percentage' => $percentage,
                'fee_amount' => $feeKobo / 100,
                'net_payout' => ($totalKobo - $feeKobo) / 100,
                'share_quantity' => $refundable['shares'],
                'share_refund' => $shareKobo / 100,
                'checked_at' => now(),
            ]);

            $this->log(
                'membership.exit.submitted',
                $request,
                'member',
                $lockedMember->id,
                [
                    'total_savings' => $totalKobo / 100,
                    'fee_percentage' => $percentage,
                    'net_payout' => ($totalKobo - $feeKobo) / 100,
                    'share_refund' => $shareKobo / 100,
                    'total_payout' => ($totalKobo - $feeKobo + $shareKobo) / 100,
                ],
            );

            return $request;
        });
    }

    public function cancel(MembershipExitRequest $exitRequest, User $member): MembershipExitRequest
    {
        return DB::transaction(function () use ($exitRequest, $member): MembershipExitRequest {
            $locked = MembershipExitRequest::whereKey($exitRequest->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->user_id !== $member->id) {
                throw new DomainException('You can only cancel your own exit application.');
            }

            if ($locked->status === 'cancelled') {
                return $locked;
            }

            if ($locked->status !== 'pending') {
                throw new DomainException('Only pending exit applications can be cancelled.');
            }

            $locked->update(['status' => 'cancelled']);

            $this->log('membership.exit.cancelled', $locked, 'member', $member->id, []);

            return $locked;
        });
    }

    public function approve(MembershipExitRequest $exitRequest, User $admin): MembershipExitRequest
    {
        return DB::transaction(function () use ($exitRequest, $admin): MembershipExitRequest {
            $locked = MembershipExitRequest::whereKey($exitRequest->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === 'approved') {
                return $locked->loadMissing(['journalEntry']);
            }

            if ($locked->status !== 'pending') {
                throw new DomainException('Only pending exit applications can be approved.');
            }

            $member = User::whereKey($locked->user_id)->lockForUpdate()->firstOrFail();

            $this->assertNoOutstandingLoans($member);

            $accounts = UserSavingsAccount::where('user_id', $member->id)
                ->where('status', '!=', 'closed')
                ->where('balance', '>', 0)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            // Use the percentage the member applied under, not the current setting.
            $rows = $this->allocate($accounts, (float) $locked->fee_percentage);

            $totalKobo = array_sum(array_column($rows, 'balance_kobo'));
            $feeKobo = array_sum(array_column($rows, 'fee_kobo'));
            $refundable = $this->shares->refundable($member);
            $shareKobo = $refundable['kobo'];

            if ($totalKobo <= 0 && $shareKobo <= 0) {
                throw new DomainException('This member has no savings balance or share capital left to pay out.');
            }

            foreach ($rows as $row) {
                /** @var UserSavingsAccount $account */
                $account = $row['account'];

                if ($row['fee_kobo'] > 0) {
                    $this->recordContribution($account, 'fee', -$row['fee_kobo'] / 100, 'EXITFEE');
                }

                if ($row['net_kobo'] > 0) {
                    $this->recordContribution($account, 'withdrawal', -$row['net_kobo'] / 100, 'EXITWD');
                }

                $account->update(['balance' => 0, 'status' => 'closed']);
                $account->recurringDebits()->update(['status' => 'paused']);
            }

            $entry = $totalKobo > 0
                ? $this->postPayoutJournal($member, $locked, $totalKobo, $feeKobo, $admin)
                : null;

            $shareTransaction = $this->shares->refund(
                $member,
                $admin,
                'share.refund:'.$locked->id,
                'Membership exit refund',
                'payable.members',
            );

            $member->update([
                'status' => 'exited',
                'exited_at' => now(),
            ]);

            $locked->update([
                'status' => 'approved',
                'total_savings' => $totalKobo / 100,
                'fee_amount' => $feeKobo / 100,
                'net_payout' => ($totalKobo - $feeKobo) / 100,
                'share_quantity' => $shareTransaction === null ? 0 : abs($shareTransaction->quantity),
                'share_refund' => $shareKobo / 100,
                'checked_at' => now(),
                'reviewed_by_id' => $admin->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
                'journal_entry_id' => $entry?->getKey(),
                'share_transaction_id' => $shareTransaction?->getKey(),
            ]);

            $this->log(
                'membership.exit.approved',
                $locked,
                'admin',
                $admin->id,
                [
                    'total_savings' => $totalKobo / 100,
                    'fee_amount' => $feeKobo / 100,
                    'net_payout' => ($totalKobo - $feeKobo) / 100,
                    'share_refund' => $shareKobo / 100,
                    'total_payout' => ($totalKobo - $feeKobo + $shareKobo) / 100,
                    'journal_entry_id' => $entry?->getKey(),
                    'share_transaction_id' => $shareTransaction?->getKey(),
                ],
            );

            return $locked->fresh(['user', 'journalEntry']);
        });
    }

    /**
     * Finance confirms the bank transfer has been made: post the cash movement
     * against the payout payable. Approval already recognised the obligation.
     *
     * Each confirmation is keyed by attempt so a payout reversed and retried
     * posts a fresh journal instead of colliding with the original.
     */
    public function confirmPayout(MembershipExitRequest $exitRequest, User $admin, ?string $reference = null): MembershipExitRequest
    {
        return DB::transaction(function () use ($exitRequest, $admin, $reference): MembershipExitRequest {
            $locked = MembershipExitRequest::whereKey($exitRequest->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === 'paid') {
                return $locked->loadMissing(['user', 'payer']);
            }

            if ($locked->status !== 'approved') {
                throw new DomainException('Only approved exit applications can be marked paid.');
            }

            $locked->loadMissing('user');

            $netKobo = (int) round((float) $locked->net_payout * 100);
            $shareKobo = (int) round((float) $locked->share_refund * 100);
            $totalKobo = $netKobo + $shareKobo;
            $attempt = (int) $locked->payout_attempts + 1;

            if ($totalKobo > 0) {
                $this->ledger->post(new JournalPayload(
                    date: now(),
                    memo: 'Membership exit payout for '.$locked->user->name,
                    lines: [
                        JournalLine::debit('payable.members', $totalKobo, $locked->user_id, 'Membership exit payout'),
                        JournalLine::credit('cash.bank', $totalKobo, null, 'Membership exit payout'),
                    ],
                    idempotencyKey: $this->payoutKey($locked, $attempt),
                    source: $locked,
                    actorId: $admin->id,
                ));
            }

            $locked->update([
                'status' => 'paid',
                'payout_reference' => $reference,
                'paid_by_id' => $admin->id,
                'paid_at' => now(),
                'payout_attempts' => $attempt,
            ]);

            $this->log('membership.exit.paid', $locked, 'admin', $admin->id, [
                'net_payout' => $netKobo / 100,
                'share_refund' => $shareKobo / 100,
                'total_payout' => $totalKobo / 100,
                'payout_reference' => $reference,
                'attempt' => $attempt,
            ]);

            return $locked->fresh(['user', 'journalEntry', 'payer']);
        });
    }

    /**
     * Finance reports the bank transfer failed: post the mirror of the payout
     * journal (cash back in, payable restored) and return the exit to the
     * payout queue so the transfer can be retried.
     */
    public function reversePayout(MembershipExitRequest $exitRequest, User $admin, string $reason): MembershipExitRequest
    {
        if (trim($reason) === '') {
            throw new DomainException('A reversal reason is required.');
        }

        return DB::transaction(function () use ($exitRequest, $admin, $reason): MembershipExitRequest {
            $locked = MembershipExitRequest::whereKey($exitRequest->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'paid') {
                // A retry of a reversal that already posted is a no-op; an exit
                // that was never paid has nothing to reverse.
                if ((int) $locked->payout_attempts >= 1) {
                    return $locked->fresh(['user', 'reviewer', 'payer']);
                }

                throw new DomainException('Only a paid payout can be reversed.');
            }

            $locked->loadMissing('user');

            $netKobo = (int) round((float) $locked->net_payout * 100);
            $shareKobo = (int) round((float) $locked->share_refund * 100);
            $totalKobo = $netKobo + $shareKobo;

            if ($totalKobo === 0) {
                throw new DomainException('A zero-value payout has no cash movement to reverse.');
            }

            $attempt = max(1, (int) $locked->payout_attempts);
            $previousReference = $locked->payout_reference;

            if ($totalKobo > 0) {
                $this->ledger->post(new JournalPayload(
                    date: now(),
                    memo: 'Reversal of membership exit payout for '.$locked->user->name,
                    lines: [
                        JournalLine::debit('cash.bank', $totalKobo, null, 'Reversed membership exit payout'),
                        JournalLine::credit('payable.members', $totalKobo, $locked->user_id, 'Reversed membership exit payout'),
                    ],
                    idempotencyKey: $this->reversalKey($locked, $attempt),
                    source: $locked,
                    actorId: $admin->id,
                ));
            }

            $locked->update([
                'status' => 'approved',
                'payout_attempts' => $attempt,
                'payout_reference' => null,
                'paid_by_id' => null,
                'paid_at' => null,
            ]);

            $this->log('membership.exit.payout_reversed', $locked, 'admin', $admin->id, [
                'reason' => $reason,
                'net_payout' => $netKobo / 100,
                'share_refund' => $shareKobo / 100,
                'total_payout' => $totalKobo / 100,
                'previous_payout_reference' => $previousReference,
                'attempt' => $attempt,
            ]);

            return $locked->fresh(['user', 'journalEntry', 'payer']);
        });
    }

    public function reject(MembershipExitRequest $exitRequest, User $admin, string $reason): MembershipExitRequest
    {
        if (trim($reason) === '') {
            throw new DomainException('A rejection reason is required.');
        }

        return DB::transaction(function () use ($exitRequest, $admin, $reason): MembershipExitRequest {
            $locked = MembershipExitRequest::whereKey($exitRequest->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === 'rejected') {
                return $locked;
            }

            if ($locked->status !== 'pending') {
                throw new DomainException('Only pending exit applications can be rejected.');
            }

            $locked->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'reviewed_by_id' => $admin->id,
                'reviewed_at' => now(),
            ]);

            $this->log('membership.exit.rejected', $locked, 'admin', $admin->id, [
                'reason' => $reason,
            ]);

            return $locked;
        });
    }

    private function assertEligible(User $member): void
    {
        if (! $member->isMember()) {
            throw new DomainException('Only members can apply to exit the cooperative.');
        }

        if (! $member->isActive()) {
            throw new DomainException('Only active members can apply to exit the cooperative.');
        }

        if ($this->pendingRequestFor($member) !== null) {
            throw new DomainException('You already have a pending exit application.');
        }

        $this->assertNoOutstandingLoans($member);
    }

    private function assertNoOutstandingLoans(User $member): void
    {
        if ($this->outstandingLoans($member)->isNotEmpty()) {
            throw new DomainException('Settle all outstanding loans before your membership can end.');
        }
    }

    /**
     * @return Collection<int, UserSavingsAccount>
     */
    private function openAccounts(User $member): Collection
    {
        return $member->savingsAccounts()
            ->with('savingsPlan')
            ->where('status', '!=', 'closed')
            ->where('balance', '>', 0)
            ->orderBy('id')
            ->get();
    }

    /**
     * Split each balance into an exit fee and a net payout, working in kobo so
     * fee + payout always equals the balance exactly.
     *
     * @param  Collection<int, UserSavingsAccount>  $accounts
     * @return list<array{account: UserSavingsAccount, balance_kobo: int, fee_kobo: int, net_kobo: int}>
     */
    private function allocate(Collection $accounts, float $percentage): array
    {
        $rows = [];

        foreach ($accounts as $account) {
            $balanceKobo = (int) round((float) $account->balance * 100);

            if ($balanceKobo <= 0) {
                continue;
            }

            $feeKobo = (int) round($balanceKobo * $percentage / 100);

            $rows[] = [
                'account' => $account,
                'balance_kobo' => $balanceKobo,
                'fee_kobo' => $feeKobo,
                'net_kobo' => $balanceKobo - $feeKobo,
            ];
        }

        return $rows;
    }

    private function recordContribution(
        UserSavingsAccount $account,
        string $type,
        float $amount,
        string $prefix
    ): SavingsContribution {
        return SavingsContribution::create([
            'user_savings_account_id' => $account->id,
            'amount' => $amount,
            'type' => $type,
            'status' => 'completed',
            'reference' => $prefix.'-'.strtoupper(Str::random(8)),
            'declared_at' => now(),
            'confirmed_at' => now(),
        ]);
    }

    private function postPayoutJournal(
        User $member,
        MembershipExitRequest $exitRequest,
        int $totalKobo,
        int $feeKobo,
        User $admin
    ): JournalEntry {
        $netKobo = $totalKobo - $feeKobo;

        $lines = [
            JournalLine::debit('savings.control', $totalKobo, $member->id, 'Membership exit'),
        ];

        if ($feeKobo > 0) {
            $lines[] = JournalLine::credit('revenue.fees', $feeKobo, null, 'Membership exit fee');
        }

        if ($netKobo > 0) {
            $lines[] = JournalLine::credit('payable.members', $netKobo, $member->id, 'Membership exit payout');
        }

        return $this->ledger->post(new JournalPayload(
            date: now(),
            memo: 'Membership exit payout for '.$member->name,
            lines: $lines,
            idempotencyKey: 'membership.exit:'.$exitRequest->id,
            source: $exitRequest,
            actorId: $admin->id,
        ));
    }

    /**
     * The first payout keeps the original key; a retry after a reversal is
     * suffixed with its attempt so it posts its own journal.
     */
    private function payoutKey(MembershipExitRequest $exitRequest, int $attempt): string
    {
        return $attempt <= 1
            ? 'membership.exit.payout:'.$exitRequest->id
            : 'membership.exit.payout:'.$exitRequest->id.':'.$attempt;
    }

    private function reversalKey(MembershipExitRequest $exitRequest, int $attempt): string
    {
        return $attempt <= 1
            ? 'membership.exit.payout_reversal:'.$exitRequest->id
            : 'membership.exit.payout_reversal:'.$exitRequest->id.':'.$attempt;
    }

    /**
     * @param  array<string, mixed>  $newValues
     */
    private function log(
        string $action,
        MembershipExitRequest $exitRequest,
        string $actorType,
        string $actorId,
        array $newValues
    ): void {
        ActivityLog::create([
            'actor_id' => $actorId,
            'actor_type' => $actorType,
            'action' => $action,
            'subject_type' => MembershipExitRequest::class,
            'subject_id' => $exitRequest->id,
            'new_values' => $newValues === [] ? null : $newValues,
            'metadata' => app()->bound('audit.context') ? app('audit.context') : null,
            'occurred_at' => now(),
        ]);
    }
}
