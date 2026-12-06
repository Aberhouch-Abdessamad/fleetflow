<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent to Super Admins as soon as a company registers and enters the review queue. */
class CompanyRegisteredNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Company $company)
    {
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New company awaiting review: '.$this->company->name)
            ->line("{$this->company->name} ({$this->company->legal_name}) has registered and is awaiting review.")
            ->action('Review registration', FrontendUrl::to("platform/companies/{$this->company->id}"));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'company.registered',
            'company_id' => $this->company->id,
            'company_name' => $this->company->name,
        ];
    }
}
