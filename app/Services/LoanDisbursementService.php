<?php

declare(strict_types=1);

namespace App\Services;

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\Loan;
use App\Models\User;
use Athrift\Shared\Domain\Money;
use Illuminate\Support\Facades\DB;

class LoanDisbursementService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly LoanIssuanceService $issuance,
    ) {}

    /**
     * Disburse an approved cash loan.
     */
    public function disburse(Loan $loan, User $disbursedBy): void
    {
        if ($loan->status !== 'approved') {
            throw new \Exception('Only approved loans can be disbursed.');
        }

        DB::transaction(function () use ($loan, $disbursedBy) {
            $this->issuance->activate($loan, $disbursedBy);

            $amount = Money::ofNaira((float) $loan->principal_amount)->toDecimal();
            $creditPurpose = $loan->loan_type === 'itemized' ? 'revenue.sales' : 'cash.bank';

            $this->ledger->post(new JournalPayload(
                date: now(),
                memo: 'Loan disbursement for '.$loan->user->name,
                lines: [
                    JournalLine::debit('loan.receivable', $amount, $loan->user_id, 'Loan principal'),
                    JournalLine::credit($creditPurpose, $amount, $loan->user_id, 'Loan disbursement'),
                ],
                idempotencyKey: 'loan.disbursement:'.$loan->id,
                source: $loan,
                actorId: $disbursedBy->id,
            ));

            $this->collectProcessingFee($loan, $disbursedBy);
        });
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
    }
}
