<?php

namespace App\Notifications;

use App\Models\Loan;
use App\Models\User;
use App\Notifications\Channels\TermiiSmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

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
        return ['database', 'mail', TermiiSmsChannel::class, WebPushChannel::class];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Loan Application Approved')
            ->greeting('Hello '.$this->memberName($notifiable).',')
            ->line('Your loan application for '.$this->loan->product->name.' has been approved.')
            ->line('Approved Amount: NGN '.number_format((float) $this->loan->principal_amount, 2))
            ->action('View Loan Details', route('portal.loans.show', $this->loan->id))
            ->line('Thank you for choosing our cooperative!');
    }

    /**
     * Get the web push representation of the notification.
     */
    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title('Loan approved')
            ->body('Your loan for '.$this->loan->product->name.' has been approved.')
            ->icon('/icons/icon-192.png')
            ->data(['url' => route('portal.loans.show', $this->loan->id, absolute: false)]);
    }

    /**
     * Get the Termii SMS representation of the notification.
     */
    public function toTermii(object $notifiable): string
    {
        return "Hello {$this->memberName($notifiable)}, your loan application for ".$this->loan->product->name.' has been approved. Amount: NGN '.number_format((float) $this->loan->principal_amount, 2);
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
            'url' => route('portal.loans.show', $this->loan->id, absolute: false),
        ];
    }

    private function memberName(object $notifiable): string
    {
        return $notifiable instanceof User ? $notifiable->name : 'Member';
    }
}
