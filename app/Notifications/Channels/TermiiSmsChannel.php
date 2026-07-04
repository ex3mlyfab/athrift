<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TermiiSmsChannel
{
    /**
     * Send the given notification.
     */
    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toTermii')) {
            return;
        }

        $message = $notification->toTermii($notifiable);
        $phone = $notifiable->phone ?? null;

        if (! $phone || ! $message) {
            return;
        }

        $apiKey = config('services.termii.api_key');
        if (! $apiKey) {
            Log::warning('Termii API Key is not set. SMS not sent to ' . $phone);
            return;
        }

        // Format phone number to international format without + (e.g. 2348012345678)
        // This is a naive cleanup for Nigerian numbers as an example.
        $phone = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($phone, '0')) {
            $phone = '234' . substr($phone, 1);
        }

        try {
            $response = Http::post('https://api.ng.termii.com/api/sms/send', [
                'to' => $phone,
                'from' => config('services.termii.sender_id', 'N-Alert'),
                'sms' => $message,
                'type' => 'plain',
                'channel' => 'generic',
                'api_key' => $apiKey,
            ]);

            if (! $response->successful()) {
                Log::error('Termii SMS sending failed', ['response' => $response->body()]);
            }
        } catch (\Exception $e) {
            Log::error('Termii SMS sending exception: ' . $e->getMessage());
        }
    }
}
