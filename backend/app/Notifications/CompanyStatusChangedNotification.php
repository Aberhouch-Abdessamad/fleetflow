<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\CompanyStatus;
use App\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent to company admins when their company is approved, rejected, suspended or reactivated. */
class CompanyStatusChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Company $company,
        public readonly CompanyStatus $status,
        public readonly ?string $reason = null,
    ) {
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->company->name;
        $mail = new MailMessage;

        return match ($this->status) {
            CompanyStatus::Active => $mail
                ->subject("{$name} is now active on FleetFlow")
                ->line("Your company {$name} has been approved.")
                ->line('Sign in to complete your company configuration: branches, working hours, currency and more.')
                ->action('Sign in', FrontendUrl::to('login')),
            CompanyStatus::Rejected => $mail
                ->subject("Your FleetFlow registration for {$name}")
                ->line("Unfortunately, the registration for {$name} was not approved.")
                ->line('Reason: '.($this->reason ?? 'Not specified')),
            CompanyStatus::Suspended => $mail
                ->subject("{$name} has been suspended")
                ->line("Access for {$name} has been suspended by the platform administrator.")
                ->line('Reason: '.($this->reason ?? 'Not specified')),
            CompanyStatus::Pending => $mail->subject("{$name} registration received"),
        };
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'company.status_changed',
            'company_id' => $this->company->id,
            'status' => $this->status->value,
            'reason' => $this->reason,
        ];
    }
}
