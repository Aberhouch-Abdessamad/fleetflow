<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CompanyStatus;
use App\Enums\NotificationEvent;
use App\Enums\Permission;
use App\Enums\TripStatus;
use App\Models\Company;
use App\Models\Trip;
use App\Services\Execution\TrackingService;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Operations\TripStateMachine;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

/**
 * Every minute: GPS signal loss / unexpected stops for running trips, and
 * flag trips still under way well past their expected arrival as DELAYED.
 */
class MonitorTrips extends Command
{
    protected $signature = 'fleetflow:monitor-trips';

    protected $description = 'Raise tracking alerts and flag overdue trips';

    public function handle(TenantContext $tenant, TrackingService $tracking, TripStateMachine $states, NotificationDispatcher $notify): int
    {
        Company::query()->where('status', CompanyStatus::Active->value)->pluck('id')->each(function (int $companyId) use ($tenant, $tracking, $states, $notify) {
            $tenant->run($companyId, function () use ($tracking, $states, $notify, $companyId) {
                $running = Trip::query()->with('vehicle')->whereIn('status', [TripStatus::InProgress->value, TripStatus::Delayed->value])->get();

                foreach ($running as $trip) {
                    $tracking->monitor($trip);

                    if ($trip->status === TripStatus::InProgress && $trip->expected_arrival_at?->lt(now()->subMinutes(15))) {
                        $states->transition($trip, TripStatus::Delayed, null, 'Expected arrival time passed');
                        $notify->send(NotificationEvent::TripDelayed, $companyId, "{$trip->reference} is overdue",
                            "Expected at {$trip->expected_arrival_at->format('H:i')} and still under way.", "/app/trips/{$trip->id}",
                            permissions: [Permission::TripsAssign->value], severity: 'warning');
                    }
                }
            });
        });

        return self::SUCCESS;
    }
}
