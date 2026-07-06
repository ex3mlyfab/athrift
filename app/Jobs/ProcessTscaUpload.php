<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use App\Models\TscaUpload;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Models\SavingsContribution;
use Illuminate\Support\Str;

class ProcessTscaUpload implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public TscaUpload $upload
    ) {}

    public function handle(): void
    {
        $this->upload->update(['status' => 'processing']);

        $defaultPlan = SavingsPlan::where('is_default', true)->first();

        if (! $defaultPlan) {
            $this->upload->update(['status' => 'failed']);
            return;
        }

        $rows = $this->upload->rows()->where('status', 'pending')->get();

        foreach ($rows as $row) {
            try {
                DB::transaction(function () use ($row, $defaultPlan) {
                    $user = User::where('ippis_no', $row->ippis_no)->first();

                    if (! $user) {
                        $names = explode(' ', $row->name);
                        $firstName = $names[0] ?? '';
                        $lastName = count($names) > 1 ? array_pop($names) : '';
                        $middleName = count($names) > 1 ? implode(' ', array_slice($names, 1)) : null;

                        $user = User::create([
                            'ippis_no' => $row->ippis_no,
                            'first_name' => $firstName,
                            'last_name' => $lastName,
                            'middle_name' => $middleName,
                            'email' => $row->ippis_no . '@athrift.local',
                            'password' => Hash::make('Master1234'),
                            'type' => 'member',
                            'status' => 'active',
                            'requires_password_change' => true,
                        ]);
                    }

                    $savingsAccount = UserSavingsAccount::firstOrCreate(
                        ['user_id' => $user->id, 'savings_plan_id' => $defaultPlan->id],
                        ['balance' => 0, 'status' => 'active']
                    );

                    SavingsContribution::create([
                        'user_savings_account_id' => $savingsAccount->id,
                        'amount' => $row->amount,
                        'type' => 'deposit',
                        'status' => 'completed',
                        'reference' => 'TSCA-' . $this->upload->month . '-' . $this->upload->year . '-' . Str::random(6),
                    ]);

                    $savingsAccount->increment('balance', $row->amount);

                    $row->update(['status' => 'processed']);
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
