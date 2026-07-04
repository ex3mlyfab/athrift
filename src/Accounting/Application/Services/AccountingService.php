<?php

namespace Athrift\Accounting\Application\Services;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use Exception;
use Illuminate\Support\Facades\DB;

class AccountingService
{
    /**
     * Post a draft journal entry to the ledger.
     */
    public function postJournal(JournalEntry $entry): void
    {
        if ($entry->status !== 'draft') {
            throw new Exception('Only draft journals can be posted.');
        }

        // Validate debits equal credits
        $debits = $entry->lines()->where('type', 'debit')->sum('amount');
        $credits = $entry->lines()->where('type', 'credit')->sum('amount');

        if ($debits !== $credits) {
            throw new Exception("Journal entry must balance (Debits: $debits, Credits: $credits).");
        }

        DB::transaction(function () use ($entry) {
            $entry->update([
                'status' => 'posted',
                'posted_at' => now(),
            ]);

            // For an immutable ledger, recording the balance_after per line is needed.
            // This is a simplified version. A real system locks the account rows for update
            // and computes the rolling balance for `balance_after`.
            foreach ($entry->lines as $line) {
                // Here we just mark recorded_at
                $line->update(['recorded_at' => now()]);
            }
        });
    }

    /**
     * Pay a payment voucher.
     */
    public function payVoucher(PaymentVoucher $voucher, string $cashAccountId): void
    {
        if ($voucher->status !== 'approved') {
            throw new Exception('Only approved vouchers can be paid.');
        }

        DB::transaction(function () use ($voucher, $cashAccountId) {
            $voucher->update([
                'status' => 'paid',
                'paid_at' => now(),
            ]);

            $journal = JournalEntry::create([
                'reference' => 'PAY-'.$voucher->voucher_number,
                'description' => 'Payment for Voucher: '.$voucher->description,
                'transaction_date' => now()->toDateString(),
                'status' => 'posted',
                'posted_at' => now(),
            ]);

            // Debit the expense/payable account
            $journal->lines()->create([
                'account_id' => $voucher->account_id,
                'type' => 'debit',
                'amount' => $voucher->amount,
                'currency' => $voucher->currency,
                'reference_type' => PaymentVoucher::class,
                'reference_id' => $voucher->id,
                'recorded_at' => now(),
            ]);

            // Credit the cash account
            $journal->lines()->create([
                'account_id' => $cashAccountId,
                'type' => 'credit',
                'amount' => $voucher->amount,
                'currency' => $voucher->currency,
                'reference_type' => PaymentVoucher::class,
                'reference_id' => $voucher->id,
                'recorded_at' => now(),
            ]);
        });
    }
}
