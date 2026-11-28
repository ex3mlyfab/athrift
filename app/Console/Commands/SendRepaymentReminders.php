<?php

namespace App\Console\Commands;

use App\Models\LoanRepayment;
use App\Notifications\RepaymentReminderNotification;
use Illuminate\Console\Command;

class SendRepaymentReminders extends Command
{
    protected $signature = 'app:send-repayment-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send repayment reminders for loans due in 3 days';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dueIn3Days = now()->addDays(3)->toDateString();

        $repayments = LoanRepayment::with('loan.user')
            ->where('status', 'pending')
            ->whereDate('due_date', $dueIn3Days)
            ->get();

        foreach ($repayments as $repayment) {
            $repayment->loan->user->notify(new RepaymentReminderNotification($repayment));
        }

        $this->info('Sent '.$repayments->count().' repayment reminders.');

        return self::SUCCESS;
    }
}
