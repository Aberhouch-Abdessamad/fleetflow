<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The single notification class for operational events. All content is
 * resolved when the event happens, so queued delivery needs no tenant queries.
 */
class FleetNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{in_app: bool, email: bool, sms: bool}  $channels
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly NotificationEvent $event,
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $path,
        public readonly array $channels,
        public readonly array $data = [],
        public readonly string $severity = 'info',
    ) {
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        $via = [];
        if ($this->channels['in_app']) {
            $via[] = 'database';
            $via[] = 'broadcast';
        }
        if ($this->channels['email'] && filled($notifiable->email ?? null)) {
            $via[] = 'mail';
        }
        if ($this->channels['sms'] && filled($notifiable->phone ?? null)) {
            $via[] = SmsChannel::class;
        }

        return $via;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->title)->greeting('Hello '.($notifiable->name ?? '').',')->line($this->body);

        return $this->path ? $mail->action('Open in FleetFlow', FrontendUrl::to($this->path)) : $mail;
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => $this->event->value,
            'title' => $this->title,
            'body' => $this->body,
            'path' => $this->path,
            'severity' => $this->severity,
            'data' => $this->data,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function toSms(object $notifiable): string
    {
        return mb_substr($this->title.': '.$this->body, 0, 300);
    }
}
