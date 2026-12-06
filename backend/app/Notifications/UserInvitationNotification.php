<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent when a company admin creates an account. The user chooses their own
 * password through a password-broker token; admins never see passwords.
 */
class UserInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        #[\SensitiveParameter] public readonly string $token,
        public readonly string $companyName,
    ) {
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = FrontendUrl::to('reset-password', [
            'token' => $this->token,
            'email' => $notifiable->email,
            'invite' => 1,
        ]);

        return (new MailMessage)
            ->subject("You've been invited to {$this->companyName} on FleetFlow")
            ->greeting('Hello '.$notifiable->name.',')
            ->line("An account has been created for you at {$this->companyName}.")
            ->action('Set your password', $url)
            ->line('For security reasons this link expires. Ask your administrator for a new one if needed.');
    }
}
