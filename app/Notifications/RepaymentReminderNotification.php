<?php

namespace App\Notifications;

use App\Models\LoanRepayment;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RepaymentReminderNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public LoanRepayment $repayment)
    {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail', \App\Notifications\Channels\TermiiSmsChannel::class];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): \Illuminate\Notifications\Messages\MailMessage
    {
        return (new \Illuminate\Notifications\Messages\MailMessage)
            ->subject('Upcoming Loan Repayment Reminder')
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('This is a reminder that your loan repayment of NGN ' . number_format($this->repayment->amount, 2) . ' is due on ' . $this->repayment->due_date->format('M d, Y') . '.')
            ->action('Make Payment', route('portal.loans.show', $this->repayment->loan_id))
            ->line('Please ensure your account is funded to avoid late fees.');
    }

    /**
     * Get the Termii SMS representation of the notification.
     */
    public function toTermii(object $notifiable): string
    {
        return "Reminder: Your loan repayment of NGN " . number_format($this->repayment->amount, 2) . " is due on " . $this->repayment->due_date->format('M d, Y') . ". Ensure account is funded.";
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'repayment_id' => $this->repayment->id,
            'message' => 'Your loan repayment of NGN '.number_format((float) $this->repayment->amount, 2).' is due on '.Carbon::parse($this->repayment->due_date)->format('M d, Y').'.',
        ];
    }
}
