<?php

namespace App\Jobs;

use App\Models\SavingsPlan;
use App\Models\TscaUpload;
use App\Models\UserSavingsAccount;
use App\Services\SavingsService;
use App\Services\UploadMemberResolver;
use DomainException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessTscaUpload implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public TscaUpload $upload
    ) {}

    public function handle(): void
    {
        if ($this->upload->status === 'completed') {
            return;
        }

        $this->upload->update(['status' => 'processing']);

        $defaultPlan = SavingsPlan::where('is_default', true)->first();

        if (! $defaultPlan) {
            $this->upload->update(['status' => 'failed']);

            return;
        }

        $members = app(UploadMemberResolver::class);
        $savings = app(SavingsService::class);

        $rows = $this->upload->rows()->where('status', 'pending')->get();

        foreach ($rows as $row) {
            try {
                DB::transaction(function () use ($row, $defaultPlan, $members, $savings) {
                    $amount = (float) $row->amount;

                    if ($amount <= 0) {
                        throw new DomainException('The row amount must be greater than zero.');
                    }

                    $user = $members->resolve((string) $row->ippis_no, $row->name);

                    $savingsAccount = UserSavingsAccount::firstOrCreate(
                        ['user_id' => $user->id, 'savings_plan_id' => $defaultPlan->id],
                        ['balance' => 0, 'status' => 'active']
                    );

                    $savings->deposit(
                        $savingsAccount,
                        $amount,
                        'tsca:'.$this->upload->id.':'.$row->id,
                        $this->upload->approver_id,
                    );

                    $row->update(['status' => 'processed']);
                });
            } catch (Throwable $e) {
                $row->update([
                    'status' => 'failed',
                    'error_message' => $e->getMessage(),
                ]);
            }
        }

        $this->upload->update(['status' => 'completed']);
    }
}
