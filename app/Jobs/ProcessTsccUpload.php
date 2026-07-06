<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use App\Models\TsccUpload;
use App\Models\User;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use Illuminate\Support\Str;

class ProcessTsccUpload implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public TsccUpload $upload
    ) {}

    public function handle(): void
    {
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

        $rows = $this->upload->rows()->where('status', 'pending')->get();

        foreach ($rows as $row) {
            try {
                DB::transaction(function () use ($row, $specialLoanProduct) {
                    $user = User::where('ippis_no', $row->ippis_no)->first();
                    $isNewUser = false;

                    if (! $user) {
                        $names = explode(' ', $row->name);
                        $firstName = $names[0] ?? '';
                        $lastName = count($names) > 1 ? array_pop($names) : '';
                        $middleName = count($names) > 1 ? implode(' ', array_slice($names, 1)) : null;

                        $user = User::create([
                            'id' => (string) str()->ulid(),
                            'ippis_no' => $row->ippis_no,
                            'first_name' => $firstName,
                            'last_name' => $lastName,
                            'middle_name' => $middleName,
                            'email' => strtolower($row->ippis_no) . '@athrift.local',
                            'password' => Hash::make('Master1234'),
                            'type' => 'member',
                            'status' => 'active',
                            'requires_password_change' => true,
                        ]);
                        $isNewUser = true;
                    }

                    $loan = null;

                    if ($isNewUser) {
                        // Create the special loan for the new user
                        $loan = $user->loans()->create([
                            'id' => (string) str()->ulid(),
                            'loan_product_id' => $specialLoanProduct->id,
                            'loan_type' => $specialLoanProduct->type,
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
                    } else {
                        // Look for loans on member profile matching the amount
                        $loans = $user->loans()->where('status', 'active')->get();
                        
                        $loan = $loans->first(function ($l) use ($row) {
                            $expectedRepayment = $l->tenure_months > 0 ? $l->total_payable / $l->tenure_months : 0;
                            // Match within a small tolerance to handle floating point issues
                            return abs($expectedRepayment - $row->amount) < 1.0;
                        });

                        // Fallback if no specific amount match found but has active loans
                        if (!$loan && $loans->isNotEmpty()) {
                            $loan = $loans->first();
                        }
                    }

                    if ($loan) {
                        // Update repayment for the month
                        LoanRepayment::create([
                            'id' => (string) str()->ulid(),
                            'loan_id' => $loan->id,
                            'amount' => $row->amount,
                            'principal_portion' => $row->amount,
                            'interest_portion' => 0,
                            'due_date' => now(),
                            'status' => 'paid',
                            'paid_at' => now(),
                            'payment_method' => 'TSCC Upload',
                        ]);

                        $loan->decrement('balance', $row->amount);
                        $row->update(['status' => 'processed']);
                    } else {
                        throw new \Exception("Could not find or create a matching loan for repayment.");
                    }
                });
            } catch (\Exception $e) {
                $row->update([
                    'status' => 'failed',
                    'error_message' => $e->getMessage()
                ]);
            }
        }

        $this->upload->update(['status' => 'completed']);
    }
}
