<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * SMS through an external HTTP gateway, configured in config/services.php
 * (`sms.driver`). The default "log" driver only writes to the log, so SMS is
 * never sent unless an integration is explicitly configured.
 */
class SmsChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toSms') || blank($notifiable->phone ?? null)) {
            return;
        }

        $message = $notification->toSms($notifiable);
        $config = config('services.sms');

        if (($config['driver'] ?? 'log') !== 'http' || blank($config['url'] ?? null)) {
            Log::info('SMS (log driver)', ['to' => $notifiable->phone, 'message' => $message]);

            return;
        }

        Http::withToken((string) $config['token'])
            ->timeout(10)
            ->post((string) $config['url'], [
                'to' => $notifiable->phone,
                'from' => $config['from'] ?? null,
                'message' => $message,
            ])
            ->throw();
    }
}
