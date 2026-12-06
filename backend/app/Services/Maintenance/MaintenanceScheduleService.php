<?php

declare(strict_types=1);

namespace App\Services\Maintenance;

use App\Exceptions\BusinessRuleException;
use App\Models\MaintenanceSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Carbon;

/** Preventive maintenance rules: every N km and/or every N days. */
final class MaintenanceScheduleService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @param array<string, mixed> $data */
    public function save(?MaintenanceSchedule $schedule, array $data, User $by): MaintenanceSchedule
    {
        $schedule ??= new MaintenanceSchedule();
        $original = $schedule->getAttributes();
        // Columns with database defaults: an explicit null means "keep the default".
        $data = array_filter($data, fn ($v, $k) => ! ($v === null && in_array($k, ['source', 'is_active'], true)), ARRAY_FILTER_USE_BOTH);
        $schedule->fill($data);

        if (! $schedule->interval_km && ! $schedule->interval_days) {
            throw new BusinessRuleException('Set a distance interval, a time interval, or both.', 'VALIDATION_FAILED', ['interval_km' => ['Required without a time interval.']]);
        }

        $vehicle = Vehicle::query()->withTrashed()->findOrFail($schedule->vehicle_id);
        $schedule->last_performed_km ??= $vehicle->current_mileage;
        $schedule->last_performed_on ??= today();
        $schedule->is_active ??= true;
        $this->recompute($schedule);
        $schedule->save();

        $original === []
            ? $this->audit->log('maintenance_schedule.created', $schedule, new: $schedule->only(['vehicle_id', 'maintenance_type', 'interval_km', 'interval_days']), actor: $by)
            : $this->audit->logChanges('maintenance_schedule.updated', $schedule, $original);

        return $schedule;
    }

    /** After a service: restart the interval from the work just done. */
    public function markPerformed(MaintenanceSchedule $schedule, int $odometer, Carbon $on): void
    {
        $schedule->last_performed_km = $odometer;
        $schedule->last_performed_on = $on;
        $schedule->last_alerted_at = null;
        $this->recompute($schedule);
        $schedule->save();
    }

    public function recompute(MaintenanceSchedule $schedule): void
    {
        $schedule->next_due_km = $schedule->interval_km && $schedule->last_performed_km !== null
            ? $schedule->last_performed_km + $schedule->interval_km : null;
        $schedule->next_due_on = $schedule->interval_days && $schedule->last_performed_on
            ? $schedule->last_performed_on->copy()->addDays($schedule->interval_days) : null;
    }

    /**
     * Where a schedule stands for its vehicle.
     *
     * @return array{state: 'ok'|'due_soon'|'overdue', km_left: ?int, days_left: ?int}
     */
    public function state(MaintenanceSchedule $schedule, int $currentKm, int $reminderKm, int $reminderDays): array
    {
        $kmLeft = $schedule->next_due_km !== null ? $schedule->next_due_km - $currentKm : null;
        $daysLeft = $schedule->next_due_on !== null ? (int) today()->diffInDays($schedule->next_due_on, false) : null;

        $state = match (true) {
            ($kmLeft !== null && $kmLeft <= 0) || ($daysLeft !== null && $daysLeft < 0) => 'overdue',
            ($kmLeft !== null && $kmLeft <= $reminderKm) || ($daysLeft !== null && $daysLeft <= $reminderDays) => 'due_soon',
            default => 'ok',
        };

        return ['state' => $state, 'km_left' => $kmLeft, 'days_left' => $daysLeft];
    }
}
