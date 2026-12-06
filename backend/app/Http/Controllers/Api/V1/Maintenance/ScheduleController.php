<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Maintenance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Maintenance\ScheduleRequest;
use App\Models\CompanySetting;
use App\Models\MaintenanceSchedule;
use App\Services\Maintenance\MaintenanceScheduleService;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleController extends Controller
{
    public function __construct(private readonly MaintenanceScheduleService $schedules)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', MaintenanceSchedule::class);
        $request->validate(['vehicle_id' => ['nullable', 'integer']]);
        $rules = CompanySetting::query()->value('maintenance_rules');
        $rules = is_string($rules) ? json_decode($rules, true) : ($rules ?? []);

        $rows = MaintenanceSchedule::query()->with('vehicle:id,registration_number,name,current_mileage,deleted_at')
            ->when($request->query('vehicle_id'), fn ($q, $v) => $q->where('vehicle_id', $v))
            ->orderBy('next_due_on')->get()
            ->filter(fn ($s) => $s->vehicle !== null)
            ->map(fn (MaintenanceSchedule $s) => $this->present($s, (int) ($rules['reminder_km_before'] ?? 1000), (int) ($rules['reminder_days_before'] ?? 14)))
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function store(ScheduleRequest $request): JsonResponse
    {
        $this->authorize('manage', MaintenanceSchedule::class);
        $schedule = $this->schedules->save(null, $request->validated(), $request->user());

        return response()->json(['data' => $this->present($schedule->load('vehicle'), 1000, 14)], 201);
    }

    public function update(ScheduleRequest $request, MaintenanceSchedule $maintenanceSchedule): JsonResponse
    {
        $this->authorize('manage', $maintenanceSchedule);
        $schedule = $this->schedules->save($maintenanceSchedule, $request->validated(), $request->user());

        return response()->json(['data' => $this->present($schedule->load('vehicle'), 1000, 14)]);
    }

    public function destroy(Request $request, MaintenanceSchedule $maintenanceSchedule, AuditLogger $audit): JsonResponse
    {
        $this->authorize('manage', $maintenanceSchedule);
        $audit->log('maintenance_schedule.deleted', $maintenanceSchedule, old: $maintenanceSchedule->only(['vehicle_id', 'maintenance_type', 'interval_km', 'interval_days']));
        $maintenanceSchedule->delete();

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function present(MaintenanceSchedule $s, int $reminderKm, int $reminderDays): array
    {
        return [
            'id' => $s->id,
            'vehicle' => $s->vehicle?->only(['id', 'registration_number', 'name', 'current_mileage']),
            'maintenance_type' => $s->maintenance_type->value,
            'source' => $s->source,
            'interval_km' => $s->interval_km,
            'interval_days' => $s->interval_days,
            'last_performed_km' => $s->last_performed_km,
            'last_performed_on' => $s->last_performed_on?->toDateString(),
            'next_due_km' => $s->next_due_km,
            'next_due_on' => $s->next_due_on?->toDateString(),
            'is_active' => $s->is_active,
            'notes' => $s->notes,
            ...($s->is_active && $s->vehicle ? $this->schedules->state($s, $s->vehicle->current_mileage, $reminderKm, $reminderDays) : ['state' => 'inactive', 'km_left' => null, 'days_left' => null]),
        ];
    }
}
