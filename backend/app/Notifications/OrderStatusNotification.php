<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\OrderStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Customer-facing order updates with a link to the limited public tracking page. */
class OrderStatusNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $reference,
        public readonly OrderStatus $status,
        #[\SensitiveParameter] public readonly string $trackingToken,
        public readonly string $companyName,
    ) {
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Order {$this->reference}: {$this->status->publicLabel()}")
            ->line("Your order {$this->reference} with {$this->companyName} has a new status: {$this->status->publicLabel()}.")
            ->action('Track your order', FrontendUrl::to("track/{$this->trackingToken}"));
    }
}
