<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Maintenance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Maintenance\WorkshopRequest;
use App\Models\Workshop;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkshopController extends Controller
{
    private const FIELDS = ['id', 'name', 'is_internal', 'contact_name', 'phone', 'email', 'address', 'notes', 'is_active'];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Workshop::class);
        $rows = Workshop::query()->withCount(['requests as open_requests_count' => fn ($q) => $q->whereIn('status', \App\Enums\MaintenanceStatus::openValues())])
            ->when(! $request->boolean('all'), fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->get();

        return response()->json(['data' => $rows->map(fn (Workshop $w) => [...$w->only(self::FIELDS), 'open_requests_count' => (int) $w->open_requests_count])]);
    }

    public function store(WorkshopRequest $request): JsonResponse
    {
        $this->authorize('manage', Workshop::class);
        $workshop = Workshop::query()->create($this->clean($request->validated()));
        $this->audit->log('workshop.created', $workshop, new: $request->validated());

        return response()->json(['data' => $workshop->only(self::FIELDS)], 201);
    }

    public function update(WorkshopRequest $request, Workshop $workshop): JsonResponse
    {
        $this->authorize('manage', $workshop);
        $original = $workshop->getAttributes();
        $workshop->fill($this->clean($request->validated()))->save();
        $this->audit->logChanges('workshop.updated', $workshop, $original);

        return response()->json(['data' => $workshop->only(self::FIELDS)]);
    }

    /** @param array<string, mixed> $data */
    private function clean(array $data): array
    {
        return array_filter($data, fn ($v, $k) => ! ($v === null && in_array($k, ['is_internal', 'is_active'], true)), ARRAY_FILTER_USE_BOTH);
    }
}
