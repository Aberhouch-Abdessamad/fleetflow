<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CompanyStatus;
use App\Enums\NotificationEvent;
use App\Enums\Permission;
use App\Enums\Priority;
use App\Enums\VehicleStatus;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\MaintenanceSchedule;
use App\Services\Maintenance\MaintenanceRequestFactory;
use App\Services\Maintenance\MaintenanceScheduleService;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

/**
 * Daily preventive maintenance check. Due-soon schedules send a reminder
 * (at most weekly); overdue schedules also open a maintenance request (one
 * open request per vehicle and type).
 */
class MonitorMaintenance extends Command
{
    protected $signature = 'fleetflow:monitor-maintenance';

    protected $description = 'Send preventive maintenance reminders and open requests for overdue schedules';

    public function handle(TenantContext $tenant, MaintenanceScheduleService $schedules, MaintenanceRequestFactory $factory, NotificationDispatcher $notify): int
    {
        $opened = 0;
        $reminded = 0;

        Company::query()->where('status', CompanyStatus::Active->value)->pluck('id')->each(function (int $companyId) use ($tenant, $schedules, $factory, $notify, &$opened, &$reminded) {
            $tenant->run($companyId, function () use ($companyId, $schedules, $factory, $notify, &$opened, &$reminded) {
                $rules = CompanySetting::query()->value('maintenance_rules');
                $rules = is_string($rules) ? json_decode($rules, true) : ($rules ?? []);
                $km = (int) ($rules['reminder_km_before'] ?? 1000);
                $days = (int) ($rules['reminder_days_before'] ?? 14);

                MaintenanceSchedule::query()->where('is_active', true)->with('vehicle')->chunkById(200, function ($chunk) use ($companyId, $schedules, $factory, $notify, $km, $days, &$opened, &$reminded) {
                    foreach ($chunk as $schedule) {
                        $vehicle = $schedule->vehicle;
                        if ($vehicle === null || $vehicle->trashed() || $vehicle->status === VehicleStatus::Inactive) {
                            continue;
                        }

                        $state = $schedules->state($schedule, $vehicle->current_mileage, $km, $days);
                        if ($state['state'] === 'ok') {
                            continue;
                        }
                        if ($schedule->last_alerted_at && $schedule->last_alerted_at->gt(now()->subDays(7))) {
                            continue;
                        }

                        $type = ucwords(strtolower(str_replace('_', ' ', $schedule->maintenance_type->value)));
                        $when = collect([
                            $state['km_left'] !== null ? ($state['km_left'] <= 0 ? abs($state['km_left']).' km overdue' : "{$state['km_left']} km left") : null,
                            $state['days_left'] !== null ? ($state['days_left'] < 0 ? abs($state['days_left']).' days overdue' : "due in {$state['days_left']} days") : null,
                        ])->filter()->implode(', ');

                        $path = "/maintenance/schedules?vehicle_id={$vehicle->id}";
                        if ($state['state'] === 'overdue') {
                            $request = $factory->open($vehicle, $schedule->maintenance_type, "Preventive {$type} overdue ({$when}).", 'SCHEDULE', null, Priority::High, $schedule->id);
                            $path = "/maintenance/requests/{$request->id}";
                            $opened++;
                        }

                        $notify->send(
                            NotificationEvent::MaintenanceDue, $companyId,
                            "{$type} ".($state['state'] === 'overdue' ? 'overdue' : 'due soon')." for {$vehicle->registration_number}",
                            ucfirst($when).'.', $path,
                            permissions: [Permission::MaintenanceManage->value, Permission::VehiclesManage->value],
                            severity: $state['state'] === 'overdue' ? 'warning' : 'info',
                        );
                        $schedule->forceFill(['last_alerted_at' => now()])->save();
                        $reminded++;
                    }
                });
            });
        });

        $this->info("Reminders sent: {$reminded}. Requests opened: {$opened}.");

        return self::SUCCESS;
    }
}
