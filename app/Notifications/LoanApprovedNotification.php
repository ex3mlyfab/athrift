<?php

namespace App\Notifications;

use App\Models\Loan;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LoanApprovedNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public Loan $loan)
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
            ->subject('Loan Application Approved')
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('Your loan application for ' . $this->loan->loanProduct->name . ' has been approved.')
            ->line('Approved Amount: NGN ' . number_format($this->loan->principal_amount, 2))
            ->action('View Loan Details', route('portal.loans.show', $this->loan->id))
            ->line('Thank you for choosing our cooperative!');
    }

    /**
     * Get the Termii SMS representation of the notification.
     */
    public function toTermii(object $notifiable): string
    {
        return "Hello {$notifiable->name}, your loan application for {$this->loan->loanProduct->name} has been approved. Amount: NGN " . number_format($this->loan->principal_amount, 2);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'loan_id' => $this->loan->id,
            'message' => 'Your loan application for '.$this->loan->product->name.' has been approved.',
        ];
    }
}
