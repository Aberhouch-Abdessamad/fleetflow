<?php

declare(strict_types=1);

namespace App\Services\Execution;

use App\Enums\NotificationEvent;
use App\Enums\Permission;
use App\Enums\TrackingAlertType;
use App\Events\TrackingAlertRaised;
use App\Events\VehicleLocationUpdated;
use App\Exceptions\BusinessRuleException;
use App\Models\CompanySetting;
use App\Models\Geofence;
use App\Models\GeofenceEvent;
use App\Models\TrackingAlert;
use App\Models\TrackingLocation;
use App\Models\Trip;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\Geo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * GPS ingestion and alerting.
 *
 * Positions come only from the driver's device, with their permission,
 * while a trip is running. Simulated positions exist only in explicitly
 * enabled demo mode and are always stored and shown as demo data.
 */
final class TrackingService
{
    /** Alerts of the same type for the same trip are not repeated within this window. */
    private const ALERT_COOLDOWN_MINUTES = 15;

    public function __construct(private readonly NotificationDispatcher $notify)
    {
    }

    /**
     * @param  list<array{latitude: float, longitude: float, recorded_at: string, speed_kmh?: ?float, heading?: ?int, accuracy_m?: ?float}>  $points
     * @return array{accepted: int, rejected: int}
     */
    public function ingest(Trip $trip, array $points, bool $demo = false): array
    {
        if (! $trip->status->isRunning()) {
            throw new BusinessRuleException('Locations are only accepted while the trip is under way.', 'TRIP_NOT_RUNNING');
        }

        $settings = $this->settings($trip->company_id);
        $minInterval = (int) $settings->trackingRule('min_update_interval_seconds');
        $earliest = $trip->actual_departure_at?->copy()->subMinutes(5) ?? now()->subHour();
        $latest = now()->addMinutes(2);

        $last = TrackingLocation::query()->where('trip_id', $trip->id)->latest('recorded_at')->first();
        $accepted = 0;
        $rejected = 0;

        $points = collect($points)->sortBy('recorded_at')->values();

        foreach ($points as $p) {
            $at = Carbon::parse($p['recorded_at']);

            // Reject stale, future, out-of-order or too-frequent points, and implausible jumps.
            if ($at->lt($earliest) || $at->gt($latest) || ($last && $at->lte($last->recorded_at))
                || ($last && $last->recorded_at->diffInSeconds($at) < max(1, $minInterval / 2))
                || ($last && $this->impliedSpeed($last, $p, $at) > 250)) {
                $rejected++;

                continue;
            }

            $location = new TrackingLocation([
                'trip_id' => $trip->id, 'vehicle_id' => $trip->vehicle_id, 'driver_id' => $trip->driver_id,
                'latitude' => (float) $p['latitude'], 'longitude' => (float) $p['longitude'],
                'speed_kmh' => isset($p['speed_kmh']) ? (float) $p['speed_kmh'] : null,
                'heading' => isset($p['heading']) ? (int) $p['heading'] : null,
                'accuracy_m' => isset($p['accuracy_m']) ? (float) $p['accuracy_m'] : null,
                'recorded_at' => $at, 'received_at' => now(), 'is_demo' => $demo,
            ]);
            $location->company_id = $trip->company_id;
            $location->save();

            $this->evaluate($trip, $location, $last, $settings);
            $last = $location;
            $accepted++;
        }

        if ($last && $accepted > 0) {
            // Signal is back: close any open signal-loss alert.
            TrackingAlert::query()->where('trip_id', $trip->id)->where('type', TrackingAlertType::SignalLoss->value)
                ->whereNull('resolved_at')->update(['resolved_at' => now()]);
            VehicleLocationUpdated::dispatch($last);
        }

        return ['accepted' => $accepted, 'rejected' => $rejected];
    }

    /** One clearly-labelled simulated step along the planned route (demo mode only). */
    public function simulateStep(Trip $trip): ?TrackingLocation
    {
        $settings = $this->settings($trip->company_id);
        if (! $settings->trackingRule('demo_mode')) {
            throw new BusinessRuleException('Demonstration mode is disabled for your company.', 'DEMO_MODE_DISABLED');
        }

        $route = $this->plannedRoute($trip);
        if (count($route) < 2) {
            throw new BusinessRuleException('The trip needs coordinates for its origin and destination to simulate movement.', 'ROUTE_COORDINATES_MISSING');
        }

        $start = $trip->actual_departure_at ?? now();
        $duration = max(60, $start->diffInSeconds($trip->expected_arrival_at ?? $start->copy()->addHour()));
        $fraction = min(1.0, $start->diffInSeconds(now()) / $duration);
        [$lat, $lng] = Geo::along($route, $fraction);

        $this->ingest($trip, [[
            'latitude' => $lat + (mt_rand(-20, 20) / 1_000_000), 'longitude' => $lng + (mt_rand(-20, 20) / 1_000_000),
            'speed_kmh' => $fraction >= 1 ? 0 : (float) mt_rand(45, 85), 'recorded_at' => now()->toIso8601String(), 'accuracy_m' => 15,
        ]], demo: true);

        return TrackingLocation::query()->where('trip_id', $trip->id)->latest('recorded_at')->first();
    }

    /** Called every minute by the scheduler: signal loss and unexpected stops. */
    public function monitor(Trip $trip): void
    {
        $settings = $this->settings($trip->company_id);
        $last = TrackingLocation::query()->where('trip_id', $trip->id)->latest('recorded_at')->first();
        $lossAfter = (int) $settings->trackingRule('signal_loss_minutes');

        $reference = $last?->recorded_at ?? $trip->actual_departure_at;
        if ($reference && $reference->lt(now()->subMinutes($lossAfter))) {
            $open = TrackingAlert::query()->where('trip_id', $trip->id)->where('type', TrackingAlertType::SignalLoss->value)->whereNull('resolved_at')->exists();
            if (! $open) {
                $this->raise($trip, TrackingAlertType::SignalLoss, "No GPS update from {$trip->vehicle?->registration_number} for {$reference->diffForHumans(now(), true)}.", $last, (bool) $last?->is_demo, cooldown: false);
            }

            return;
        }

        if ($last) {
            $this->checkUnexpectedStop($trip, $last, (int) $settings->trackingRule('unexpected_stop_minutes'));
        }
    }

    /** @return list<array{0: float, 1: float}> */
    public function plannedRoute(Trip $trip): array
    {
        $points = [];
        if ($trip->origin_latitude !== null) {
            $points[] = [(float) $trip->origin_latitude, (float) $trip->origin_longitude];
        }
        foreach ($trip->stops()->whereNotNull('latitude')->get() as $stop) {
            $points[] = [(float) $stop->latitude, (float) $stop->longitude];
        }
        if ($trip->destination_latitude !== null) {
            $points[] = [(float) $trip->destination_latitude, (float) $trip->destination_longitude];
        }

        return $points;
    }

    private function evaluate(Trip $trip, TrackingLocation $location, ?TrackingLocation $previous, CompanySetting $settings): void
    {
        $limit = (int) $settings->trackingRule('speed_limit_kmh');
        if ($location->speed_kmh !== null && $location->speed_kmh > $limit) {
            $this->raise($trip, TrackingAlertType::Speeding, sprintf('%s at %d km/h (limit %d km/h).', $trip->vehicle?->registration_number, $location->speed_kmh, $limit), $location, $location->is_demo, ['speed_kmh' => $location->speed_kmh, 'limit' => $limit]);
        }

        $route = $this->plannedRoute($trip);
        if (count($route) >= 2) {
            $off = Geo::distanceToPolyline($location->latitude, $location->longitude, $route);
            $threshold = (int) $settings->trackingRule('route_deviation_meters');
            if ($off !== null && $off > $threshold) {
                $this->raise($trip, TrackingAlertType::RouteDeviation, sprintf('%s is %.1f km off the planned route.', $trip->vehicle?->registration_number, $off / 1000), $location, $location->is_demo, ['distance_m' => round($off)]);
            }
        }

        if ($previous) {
            $this->checkGeofences($trip, $location, $previous);
        }
    }

    private function checkGeofences(Trip $trip, TrackingLocation $now, TrackingLocation $before): void
    {
        /** @var Collection<int, Geofence> $fences */
        $fences = Geofence::query()->where('is_active', true)->get();

        foreach ($fences as $fence) {
            $wasIn = Geo::distance($before->latitude, $before->longitude, $fence->latitude, $fence->longitude) <= $fence->radius_m;
            $isIn = Geo::distance($now->latitude, $now->longitude, $fence->latitude, $fence->longitude) <= $fence->radius_m;
            if ($wasIn === $isIn) {
                continue;
            }

            $event = $isIn ? 'ENTER' : 'EXIT';
            $record = new GeofenceEvent([
                'geofence_id' => $fence->id, 'trip_id' => $trip->id, 'vehicle_id' => $trip->vehicle_id, 'event' => $event,
                'latitude' => $now->latitude, 'longitude' => $now->longitude, 'occurred_at' => $now->recorded_at, 'is_demo' => $now->is_demo,
            ]);
            $record->company_id = $trip->company_id;
            $record->save();

            if (($isIn && $fence->alert_on_enter) || (! $isIn && $fence->alert_on_exit)) {
                $this->raise($trip, $isIn ? TrackingAlertType::GeofenceEnter : TrackingAlertType::GeofenceExit,
                    sprintf('%s %s %s.', $trip->vehicle?->registration_number, $isIn ? 'entered' : 'left', $fence->name), $now, $now->is_demo, ['geofence_id' => $fence->id], cooldown: false, severity: 'INFO');
            }
        }
    }

    private function checkUnexpectedStop(Trip $trip, TrackingLocation $last, int $minutes): void
    {
        $window = TrackingLocation::query()->where('trip_id', $trip->id)
            ->where('recorded_at', '>=', now()->subMinutes($minutes))->orderBy('recorded_at')->get();

        // Need positions covering most of the window, all within 75 m of each other.
        if ($window->count() < 3 || $window->first()->recorded_at->gt(now()->subMinutes((int) ($minutes * 0.8)))) {
            return;
        }
        $first = $window->first();
        $moving = $window->contains(fn ($p) => Geo::distance($first->latitude, $first->longitude, $p->latitude, $p->longitude) > 75);
        if ($moving) {
            return;
        }

        // Stopping at a planned stop or the destination is expected.
        foreach ($this->plannedRoute($trip) as [$lat, $lng]) {
            if (Geo::distance($last->latitude, $last->longitude, $lat, $lng) < 250) {
                return;
            }
        }

        $this->raise($trip, TrackingAlertType::UnexpectedStop, "{$trip->vehicle?->registration_number} has been stationary for {$minutes}+ minutes away from any planned stop.", $last, $last->is_demo);
    }

    /** @param  array<string, mixed>  $data */
    private function raise(Trip $trip, TrackingAlertType $type, string $message, ?TrackingLocation $at, bool $demo, array $data = [], bool $cooldown = true, string $severity = 'WARNING'): void
    {
        if ($cooldown && TrackingAlert::query()->where('trip_id', $trip->id)->where('type', $type->value)
            ->where('occurred_at', '>=', now()->subMinutes(self::ALERT_COOLDOWN_MINUTES))->exists()) {
            return;
        }

        $alert = new TrackingAlert([
            'trip_id' => $trip->id, 'vehicle_id' => $trip->vehicle_id, 'driver_id' => $trip->driver_id,
            'type' => $type->value, 'severity' => $severity, 'message' => ($demo ? '[DEMO] ' : '').$message, 'data' => $data ?: null,
            'latitude' => $at?->latitude, 'longitude' => $at?->longitude, 'occurred_at' => $at?->recorded_at ?? now(), 'is_demo' => $demo,
        ]);
        $alert->company_id = $trip->company_id;
        $alert->save();

        TrackingAlertRaised::dispatch($alert);

        // Demo alerts are visible on the map but never e-mailed or texted.
        if (! $demo && $severity !== 'INFO') {
            $this->notify->send(NotificationEvent::TrackingAlert, $trip->company_id, $type->name.': '.$trip->reference, $message,
                "/app/tracking?trip={$trip->id}", permissions: [Permission::TrackingView->value], severity: 'warning');
        }
    }

    /** @param  array{latitude: float, longitude: float}  $p */
    private function impliedSpeed(TrackingLocation $from, array $p, Carbon $at): float
    {
        $seconds = max(1, $from->recorded_at->diffInSeconds($at));

        return Geo::distance($from->latitude, $from->longitude, (float) $p['latitude'], (float) $p['longitude']) / $seconds * 3.6;
    }

    private function settings(int $companyId): CompanySetting
    {
        return CompanySetting::query()->withoutGlobalScopes()->where('company_id', $companyId)->first() ?? new CompanySetting;
    }
}
