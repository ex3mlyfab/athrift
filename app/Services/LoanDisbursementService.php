<?php

declare(strict_types=1);

namespace App\Services;

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\Loan;
use App\Models\LoanDisbursement;
use App\Models\User;
use Athrift\Shared\Domain\Money;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LoanDisbursementService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly LoanIssuanceService $issuance,
        private readonly MemberReceivableService $receivables,
    ) {}

    /**
     * Snapshot the bank payout for an approved cash loan. Idempotent: one
     * prepared record per loan.
     */
    public function prepareForApproval(Loan $loan, User $preparedBy): ?LoanDisbursement
    {
        if ($loan->loan_type !== 'cash') {
            return null;
        }

        if (
            ! $loan->interest_upfront
            && (
                blank($loan->payout_bank_name)
                || blank($loan->payout_account_name)
                || blank($loan->payout_account_number)
            )
        ) {
            return null;
        }

        $loan->loadMissing('product');

        $gross = Money::ofNaira((float) $loan->principal_amount);
        $flatInterest = Money::ofNaira($loan->interest_upfront ? (float) $loan->total_interest : 0);
        $processingFee = Money::ofNaira((float) ($loan->product->processing_fee ?? 0));
        $net = $gross->amountInKobo - $flatInterest->amountInKobo - $processingFee->amountInKobo;

        if ($net <= 0) {
            throw new DomainException('The net disbursement amount must be greater than zero.');
        }

        return LoanDisbursement::firstOrCreate(
            ['loan_id' => $loan->id],
            [
                'reference' => 'LD-'.Str::ulid(),
                'status' => LoanDisbursement::STATUS_PREPARED,
                'gross_amount' => $gross->toDecimal(),
                'flat_interest' => $flatInterest->toDecimal(),
                'processing_fee' => $processingFee->toDecimal(),
                'net_amount' => Money::ofKobo($net)->toDecimal(),
                'bank_name' => $loan->payout_bank_name,
                'account_name' => $loan->payout_account_name,
                'account_number' => $loan->payout_account_number,
                'prepared_by_id' => $preparedBy->id,
                'prepared_at' => now(),
            ],
        );
    }

    /**
     * Disburse an approved cash loan.
     */
    public function disburse(Loan $loan, User $disbursedBy): void
    {
        DB::transaction(function () use ($loan, $disbursedBy): void {
            $locked = Loan::query()->whereKey($loan->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'approved') {
                throw new DomainException('Only approved loans can be disbursed.');
            }

            if ($locked->items()->exists()) {
                throw new DomainException('Sale-linked loans are settled through the order screen, not a bank disbursement.');
            }

            $locked->loadMissing(['product', 'user']);

            $this->issuance->activate($locked, $disbursedBy);

            $gross = Money::ofNaira((float) $locked->principal_amount);

            if ($locked->isUpfrontCash()) {
                $interest = Money::ofNaira((float) $locked->total_interest);
                $net = Money::ofKobo($gross->amountInKobo - $interest->amountInKobo);

                $this->ledger->post(new JournalPayload(
                    date: now(),
                    memo: 'Loan disbursement for '.$locked->user->name,
                    lines: [
                        JournalLine::debit('loan.receivable', $gross->toDecimal(), $locked->user_id, 'Loan principal'),
                        JournalLine::credit('cash.bank', $net->toDecimal(), $locked->user_id, 'Net cash disbursement'),
                        JournalLine::credit('revenue.loan_interest', $interest->toDecimal(), $locked->user_id, 'Flat interest deducted upfront'),
                    ],
                    idempotencyKey: 'loan.disbursement:'.$locked->id,
                    source: $locked,
                    actorId: $disbursedBy->id,
                ));
            } else {
                $creditPurpose = $locked->loan_type === 'itemized' ? 'revenue.sales' : 'cash.bank';

                $this->ledger->post(new JournalPayload(
                    date: now(),
                    memo: 'Loan disbursement for '.$locked->user->name,
                    lines: [
                        JournalLine::debit('loan.receivable', $gross->toDecimal(), $locked->user_id, 'Loan principal'),
                        JournalLine::credit($creditPurpose, $gross->toDecimal(), $locked->user_id, 'Loan disbursement'),
                    ],
                    idempotencyKey: 'loan.disbursement:'.$locked->id,
                    source: $locked,
                    actorId: $disbursedBy->id,
                ));
            }

            $this->collectProcessingFee($locked, $disbursedBy);
            $this->completeDisbursement($locked, $disbursedBy);
        });
    }

    /**
     * Mark the prepared payout completed, or record one for legacy cash loans.
     */
    private function completeDisbursement(Loan $loan, User $actor): void
    {
        $disbursement = $loan->disbursement()->first();

        if ($disbursement === null) {
            if ($loan->isUpfrontCash()) {
                throw new DomainException('The prepared bank disbursement is missing for this loan.');
            }

            if ($loan->loan_type !== 'cash') {
                return;
            }

            $gross = Money::ofNaira((float) $loan->principal_amount);
            $fee = Money::ofNaira((float) ($loan->product->processing_fee ?? 0));
            $netKobo = max(0, $gross->amountInKobo - $fee->amountInKobo);

            LoanDisbursement::create([
                'loan_id' => $loan->id,
                'reference' => 'LD-'.Str::ulid(),
                'status' => LoanDisbursement::STATUS_COMPLETED,
                'gross_amount' => $gross->toDecimal(),
                'flat_interest' => Money::zero()->toDecimal(),
                'processing_fee' => $fee->toDecimal(),
                'net_amount' => Money::ofKobo($netKobo)->toDecimal(),
                'bank_name' => $loan->payout_bank_name,
                'account_name' => $loan->payout_account_name,
                'account_number' => $loan->payout_account_number,
                'prepared_by_id' => $loan->approved_by_id,
                'prepared_at' => $loan->approved_at,
                'completed_by_id' => $actor->id,
                'completed_at' => now(),
            ]);

            return;
        }

        if ($disbursement->status === LoanDisbursement::STATUS_COMPLETED) {
            return;
        }

        $disbursement->update([
            'status' => LoanDisbursement::STATUS_COMPLETED,
            'completed_by_id' => $actor->id,
            'completed_at' => now(),
        ]);
    }

    /**
     * Recognise a product processing fee. Cash loans are netted from the
     * disbursement; itemized loans carry the fee as a member receivable.
     */
    private function collectProcessingFee(Loan $loan, User $actor): void
    {
        $fee = (float) $loan->product->processing_fee;

        if ($fee <= 0) {
            return;
        }

        $money = Money::ofNaira($fee)->toDecimal();
        $collected = $loan->loan_type !== 'itemized';

        $this->ledger->post(new JournalPayload(
            date: now(),
            memo: 'Loan processing fee for '.$loan->user->name,
            lines: [
                JournalLine::debit(
                    $collected ? 'cash.bank' : 'receivable.members',
                    $money,
                    $collected ? null : $loan->user_id,
                    'Loan processing fee',
                ),
                JournalLine::credit('revenue.fees', $money, null, 'Loan processing fee'),
            ],
            idempotencyKey: 'loan.processing_fee:'.$loan->id,
            source: $loan,
            actorId: $actor->id,
        ));

        if (! $collected) {
            $this->receivables->chargeLoanFee($loan, $fee);
        }
    }
}
