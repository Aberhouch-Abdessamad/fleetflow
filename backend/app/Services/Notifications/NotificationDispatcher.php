<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\NotificationEvent;
use App\Enums\UserStatus;
use App\Models\CompanySetting;
use App\Models\User;
use App\Models\UserNotificationPreference;
use App\Notifications\FleetNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission as PermissionModel;

/**
 * Central entry point for operational notifications.
 *
 * Recipients are explicit users and/or every active user of the company
 * holding one of the given permissions (role-based recipients). Channels
 * come from the company defaults, overridden by each user's preferences.
 */
final class NotificationDispatcher
{
    /**
     * @param  iterable<User>|User|null  $users
     * @param  list<string>  $permissions
     * @param  array<string, mixed>  $data
     */
    public function send(
        NotificationEvent $event,
        int $companyId,
        string $title,
        string $body,
        ?string $path = null,
        iterable|User|null $users = null,
        array $permissions = [],
        array $data = [],
        string $severity = 'info',
        ?User $exclude = null,
    ): void {
        $recipients = $this->recipients($companyId, $users, $permissions)
            ->when($exclude, fn (Collection $c) => $c->reject(fn (User $u) => $u->id === $exclude->id));

        if ($recipients->isEmpty()) {
            return;
        }

        $defaults = $this->companyDefaults($companyId, $event);
        $overrides = UserNotificationPreference::query()
            ->whereIn('user_id', $recipients->pluck('id'))
            ->where('event', $event->value)
            ->get()
            ->keyBy('user_id');

        $send = function () use ($recipients, $overrides, $defaults, $event, $title, $body, $path, $data, $severity) {
            foreach ($recipients as $user) {
                $pref = $overrides->get($user->id);
                // Users can opt out of channels the company enables, never opt in to disabled ones.
                $channels = $pref
                    ? ['in_app' => $pref->in_app && $defaults['in_app'], 'email' => $pref->email && $defaults['email'], 'sms' => $pref->sms && $defaults['sms']]
                    : $defaults;

                if (in_array(true, $channels, true)) {
                    Notification::send($user, new FleetNotification($event, $title, $body, $path, $channels, $data, $severity));
                }
            }
        };

        // Never notify about changes that end up rolled back.
        DB::transactionLevel() > 0 ? DB::afterCommit($send) : $send();
    }

    /**
     * @param  iterable<User>|User|null  $users
     * @param  list<string>  $permissions
     * @return Collection<int, User>
     */
    private function recipients(int $companyId, iterable|User|null $users, array $permissions): Collection
    {
        $explicit = collect($users instanceof User ? [$users] : ($users ?? []))
            ->filter(fn ($u) => $u instanceof User && $u->company_id === $companyId && $u->isActive());

        if ($permissions === []) {
            return $explicit->unique('id')->values();
        }

        $existing = PermissionModel::query()->whereIn('name', $permissions)->pluck('name')->all();
        $byPermission = $existing === [] ? collect() : User::query()
            ->where('company_id', $companyId)
            ->where('status', UserStatus::Active->value)
            ->permission($existing)
            ->get();

        return $explicit->concat($byPermission)->unique('id')->values();
    }

    /** @return array{in_app: bool, email: bool, sms: bool} */
    private function companyDefaults(int $companyId, NotificationEvent $event): array
    {
        $prefs = CompanySetting::query()->withoutGlobalScopes()->where('company_id', $companyId)->value('notification_preferences');
        $prefs = is_string($prefs) ? json_decode($prefs, true) : ($prefs ?? []);
        $base = $event->defaultChannels();
        $company = $prefs[$event->value] ?? [];

        return [
            'in_app' => (bool) ($company['in_app'] ?? $base['in_app']),
            'email' => (bool) ($company['email'] ?? $base['email']),
            'sms' => (bool) ($company['sms'] ?? $base['sms']),
        ];
    }
}
