<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Simple SMTP sanity check: send a test message to any address.
 *
 * Usage:
 *   php artisan mail:test you@example.com
 */
class TestMailCommand extends Command
{
    protected $signature = 'mail:test {email : Recipient address to test}';

    protected $description = 'Send a test email from FleetFlow to the given address';

    public function handle(): int
    {
        $to = $this->argument('email');
        $from = config('mail.from.address');

        Mail::raw("This is a test message from FleetFlow.\nSent from: {$from}\nRecipient: {$to}", function ($message) use ($to) {
            $message->to($to)->subject('FleetFlow SMTP test');
        });

        $this->info("Test email dispatched to {$to} using mailer [" . config('mail.default') . ']');
        $this->warn('Remember to run `php artisan queue:work` because notifications are queued.');

        return self::SUCCESS;
    }
}
