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

class LoanDisbursedNotification extends Notification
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
            ->subject('Loan Disbursed')
            ->greeting('Hello '.$this->memberName($notifiable).',')
            ->line('Your loan for '.$this->loan->product->name.' has been fully disbursed to your account.')
            ->line('Amount Disbursed: NGN '.number_format((float) $this->loan->principal_amount, 2))
            ->action('View Loan Dashboard', route('portal.loans.show', $this->loan->id))
            ->line('Your repayment schedule has started.');
    }

    /**
     * Get the web push representation of the notification.
     */
    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title('Loan disbursed')
            ->body('NGN '.number_format((float) $this->loan->principal_amount, 2).' has been disbursed to your account.')
            ->icon('/icons/icon-192.png')
            ->data(['url' => route('portal.loans.show', $this->loan->id, absolute: false)]);
    }

    /**
     * Get the Termii SMS representation of the notification.
     */
    public function toTermii(object $notifiable): string
    {
        return "Hello {$this->memberName($notifiable)}, your loan for ".$this->loan->product->name.' has been disbursed. NGN '.number_format((float) $this->loan->principal_amount, 2).' credited.';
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
            'message' => 'Your loan for '.$this->loan->product->name.' has been disbursed.',
            'url' => route('portal.loans.show', $this->loan->id, absolute: false),
        ];
    }

    private function memberName(object $notifiable): string
    {
        return $notifiable instanceof User ? $notifiable->name : 'Member';
    }
}
