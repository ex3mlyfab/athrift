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
}
