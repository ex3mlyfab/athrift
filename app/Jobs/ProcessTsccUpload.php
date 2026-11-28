<?php

namespace App\Jobs;

use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\TsccUpload;
use App\Models\User;
use App\Services\LoanRepaymentService;
use App\Services\UploadMemberResolver;
use DomainException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessTsccUpload implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public TsccUpload $upload
    ) {}

    public function handle(): void
    {
        if ($this->upload->status === 'completed') {
            return;
        }

        $this->upload->update(['status' => 'processing']);

        $specialLoanProduct = LoanProduct::firstOrCreate(
            ['name' => 'uploaded loans'],
            [
                'id' => (string) str()->ulid(),
                'type' => 'special',
                'interest_rate' => 0,
                'max_tenure_months' => 12,
                'is_active' => true,
            ]
        );

        $members = app(UploadMemberResolver::class);

        $rows = $this->upload->rows()
            ->where('status', 'pending')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $processedIppis = [];

        foreach ($rows as $row) {
            $ippis = trim((string) $row->ippis_no);

            if ($ippis !== '' && isset($processedIppis[$ippis])) {
                $row->update([
                    'status' => 'failed',
                    'error_message' => 'Duplicate IPPIS in file: an earlier row for this member was already processed.',
                ]);

                continue;
            }

            try {
                DB::transaction(function () use ($row, $specialLoanProduct, $members) {
                    $amount = (float) $row->amount;

                    if ($amount <= 0) {
                        throw new DomainException('The row amount must be greater than zero.');
                    }

                    $user = $members->resolve((string) $row->ippis_no, $row->name);

                    $loan = $user->wasRecentlyCreated
                        ? $this->createShellLoan($user, $specialLoanProduct)
                        : $this->matchLoan($user, $amount);

                    if ($loan === null) {
                        throw new DomainException('No active loan matches this repayment.');
                    }

                    $idempotencyKey = 'tscc:'.$this->upload->id.':'.$row->id;

                    if ($loan->repayments()->where('idempotency_key', $idempotencyKey)->exists()) {
                        $row->update(['status' => 'processed']);

                        return;
                    }

                    // Imported shell loans carry no receivable on the books, so
                    // there is nothing for the ledger to relieve.
                    if ((float) $loan->principal_amount <= 0) {
                        LoanRepayment::create([
                            'id' => (string) str()->ulid(),
                            'loan_id' => $loan->id,
                            'amount' => $amount,
                            'principal_portion' => $amount,
                            'interest_portion' => 0,
                            'due_date' => now(),
                            'status' => 'paid',
                            'paid_at' => now(),
                            'payment_method' => 'TSCC Upload',
                            'idempotency_key' => $idempotencyKey,
                        ]);

                        $loan->decrement('balance', $amount);
                        $row->update(['status' => 'processed']);

                        return;
                    }

                    $repayment = $this->matchingInstallment($loan, $amount);

                    if ($repayment !== null) {
                        $repayment->update([
                            'status' => 'paid',
                            'paid_at' => now(),
                            'payment_method' => 'TSCC Upload',
                            'idempotency_key' => $idempotencyKey,
                        ]);
                    } else {
                        $repayment = LoanRepayment::create([
                            'id' => (string) str()->ulid(),
                            'loan_id' => $loan->id,
                            'amount' => $amount,
                            'principal_portion' => $amount,
                            'interest_portion' => 0,
                            'due_date' => now(),
                            'status' => 'paid',
                            'paid_at' => now(),
                            'payment_method' => 'TSCC Upload',
                            'idempotency_key' => $idempotencyKey,
                        ]);
                    }

                    app(LoanRepaymentService::class)->settle(
                        $repayment,
                        'tscc',
                        $this->upload->approver_id,
                    );

                    $row->update(['status' => 'processed']);
                });

                if ($ippis !== '') {
                    $processedIppis[$ippis] = true;
                }
            } catch (Throwable $e) {
                $row->update([
                    'status' => 'failed',
                    'error_message' => $e->getMessage(),
                ]);
            }
        }

        $this->upload->update(['status' => 'completed']);
    }

    private function matchLoan(User $user, float $amount): ?Loan
    {
        $loans = $user->loans()->where('status', 'active')->get();

        $matched = $loans->first(function (Loan $loan) use ($amount): bool {
            if ($loan->tenure_months <= 0) {
                return false;
            }

            $expectedRepayment = (float) $loan->total_payable / $loan->tenure_months;

            // Uploaded amounts carry two decimals; allow sub-naira rounding drift.
            return abs($expectedRepayment - $amount) < 1.0;
        });

        return $matched ?? $loans->first();
    }

    /**
     * Find the earliest unpaid instalment that matches the uploaded amount so
     * its principal and interest split is preserved when it is settled.
     */
    private function matchingInstallment(Loan $loan, float $amount): ?LoanRepayment
    {
        return $loan->repayments()
            ->where('status', 'pending')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->first(fn (LoanRepayment $repayment): bool => abs((float) $repayment->amount - $amount) < 0.01);
    }

    private function createShellLoan(User $user, LoanProduct $product): Loan
    {
        return $user->loans()->create([
            'id' => (string) str()->ulid(),
            'loan_product_id' => $product->id,
            'loan_type' => $product->type,
            'principal_amount' => 0,
            'interest_rate' => 0,
            'tenure_months' => 1,
            'total_interest' => 0,
            'total_payable' => 0,
            'balance' => 0,
            'status' => 'active',
            'applied_at' => now(),
            'approved_at' => now(),
        ]);
    }
}
