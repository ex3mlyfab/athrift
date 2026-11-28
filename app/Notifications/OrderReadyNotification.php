<?php

namespace App\Notifications;

use App\Models\Sale;
use App\Models\User;
use App\Notifications\Channels\TermiiSmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class OrderReadyNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public Sale $sale)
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
            ->subject('Order Ready')
            ->greeting('Hello '.$this->memberName($notifiable).',')
            ->line('Your order '.$this->sale->order_no.' is '.$this->readiness().'.')
            ->action('View Order', route('portal.orders.show', $this->sale->id))
            ->line('Thank you for shopping with the cooperative!');
    }

    /**
     * Get the web push representation of the notification.
     */
    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title('Order ready')
            ->body('Order '.$this->sale->order_no.' is '.$this->readiness().'.')
            ->icon('/icons/icon-192.png')
            ->data(['url' => route('portal.orders.show', $this->sale->id, absolute: false)]);
    }

    /**
     * Get the Termii SMS representation of the notification.
     */
    public function toTermii(object $notifiable): string
    {
        return 'Hello '.$this->memberName($notifiable).', your order '.$this->sale->order_no.' is '.$this->readiness().'.';
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'order_id' => $this->sale->id,
            'message' => 'Your order '.$this->sale->order_no.' is '.$this->readiness().'.',
            'url' => route('portal.orders.show', $this->sale->id, absolute: false),
        ];
    }

    private function readiness(): string
    {
        return $this->sale->fulfilment_type === 'delivery'
            ? 'ready for dispatch'
            : 'ready for pickup';
    }

    private function memberName(object $notifiable): string
    {
        return $notifiable instanceof User ? $notifiable->name : 'Member';
    }
}
