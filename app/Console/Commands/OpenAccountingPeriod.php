<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\FiscalPeriod;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('athrift:accounting:open {period : Fiscal period name (Y-m) or ULID} {--user= : Super admin user id performing the reopen}')]
#[Description('Reopen a closed fiscal period (super admin only, audited)')]
class OpenAccountingPeriod extends Command
{
    public function handle(): int
    {
        $period = $this->resolvePeriod();

        if ($period === null) {
            $this->error('Fiscal period not found.');

            return self::FAILURE;
        }

        $actor = $this->actor();

        if ($actor === null || ! $actor->hasRole('super_admin')) {
            $this->error('Reopening a period requires --user with a super_admin account.');

            return self::FAILURE;
        }

        if ($period->status === 'open') {
            $this->info('Period ['.$period->name.'] is already open.');

            return self::SUCCESS;
        }

        ActivityLog::create([
            'actor_id' => $actor->id,
            'actor_type' => 'admin',
            'action' => 'accounting.period.reopened',
            'subject_type' => $period->getMorphClass(),
            'subject_id' => $period->id,
            'old_values' => ['status' => 'closed'],
            'new_values' => ['status' => 'open'],
            'metadata' => ['command' => 'athrift:accounting:open'],
            'occurred_at' => now(),
        ]);

        $period->update([
            'status' => 'open',
            'closed_at' => null,
            'closed_by' => null,
        ]);

        $this->info('Period ['.$period->name.'] reopened.');

        return self::SUCCESS;
    }

    private function resolvePeriod(): ?FiscalPeriod
    {
        $identifier = (string) $this->argument('period');

        return FiscalPeriod::query()->where('name', $identifier)->first()
            ?? FiscalPeriod::find($identifier);
    }

    private function actor(): ?User
    {
        $id = $this->option('user');

        return $id === null ? null : User::find($id);
    }
}
