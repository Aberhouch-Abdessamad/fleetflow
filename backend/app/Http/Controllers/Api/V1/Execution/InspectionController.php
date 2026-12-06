<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Execution;

use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Execution\InspectionSubmitRequest;
use App\Http\Requests\ReasonRequest;
use App\Http\Resources\InspectionResource;
use App\Http\Resources\InspectionTemplateResource;
use App\Models\Inspection;
use App\Models\InspectionIssue;
use App\Models\InspectionTemplate;
use App\Models\Vehicle;
use App\Rules\TenantRule;
use App\Services\Execution\InspectionService;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InspectionController extends Controller
{
    public const DETAIL = ['vehicle', 'driver', 'trip', 'performer:id,name', 'reviewer:id,name', 'items.photos', 'issues'];

    public function __construct(private readonly InspectionService $inspections)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Inspection::class);
        $request->validate([
            'status' => ['nullable', Rule::enum(InspectionStatus::class)],
            'type' => ['nullable', Rule::enum(InspectionType::class)],
            'vehicle_id' => ['nullable', 'integer', TenantRule::exists('vehicles')],
        ]);

        $query = Inspection::query()->with(['vehicle', 'driver', 'performer:id,name', 'items'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('type'), fn ($q, $t) => $q->where('type', $t))
            ->when($request->query('vehicle_id'), fn ($q, $v) => $q->where('vehicle_id', $v));

        return InspectionResource::collection(ListQuery::paginate($query, $request, searchable: ['reference'], sortable: ['created_at', 'status', 'reference']));
    }

    public function show(Inspection $inspection): InspectionResource
    {
        $this->authorize('view', $inspection);

        return new InspectionResource($inspection->load(self::DETAIL));
    }

    /** The checklist a user must complete for a vehicle. */
    public function checklist(Request $request): InspectionTemplateResource|JsonResponse
    {
        $data = $request->validate(['vehicle_id' => ['required', 'integer', TenantRule::exists('vehicles')], 'type' => ['required', Rule::enum(InspectionType::class)]]);
        $vehicle = Vehicle::query()->findOrFail($data['vehicle_id']);
        $this->authorize('create', Inspection::class);

        $template = $this->inspections->templateFor($vehicle, InspectionType::from($data['type']));

        return $template ? new InspectionTemplateResource($template) : response()->json(['data' => null]);
    }

    /** Routine inspection by fleet staff (not tied to a trip). */
    public function store(InspectionSubmitRequest $request): InspectionResource
    {
        $this->authorize('create', Inspection::class);
        abort_unless($request->user()->hasPermissionTo(Permission::InspectionsManage->value), 403);
        $vehicle = Vehicle::query()->findOrFail($request->validated('vehicle_id'));

        $inspection = $this->inspections->submit($vehicle, InspectionType::from($request->validated('type')), $request->results(), $request->user(),
            odometer: $request->validated('odometer'), notes: $request->validated('notes'));

        return new InspectionResource($inspection->load(self::DETAIL));
    }

    public function review(Request $request, Inspection $inspection): InspectionResource
    {
        $this->authorize('review', $inspection);
        $notes = $request->validate(['notes' => ['nullable', 'string', 'max:2000']])['notes'] ?? null;

        return new InspectionResource($this->inspections->review($inspection, $request->user(), $notes)->load(self::DETAIL));
    }

    public function resolveIssue(ReasonRequest $request, InspectionIssue $issue): InspectionResource
    {
        $this->authorize('review', $issue->inspection);
        $this->inspections->resolveIssue($issue, $request->user(), $request->validated('reason'));

        return new InspectionResource($issue->inspection->load(self::DETAIL));
    }

    // ---------------------------------------------------------- Templates

    public function templates(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Inspection::class);

        return InspectionTemplateResource::collection(InspectionTemplate::query()->with(['items', 'category'])->orderBy('type')->orderBy('name')->get());
    }

    public function saveTemplate(Request $request, ?InspectionTemplate $template = null): InspectionTemplateResource
    {
        abort_unless($request->user()->hasPermissionTo(Permission::InspectionsManage->value), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::enum(InspectionType::class)],
            'vehicle_category_id' => ['nullable', 'integer', TenantRule::exists('vehicle_categories')],
            'is_active' => ['boolean'],
            'items' => ['required', 'array', 'min:1', 'max:60'],
            'items.*.label' => ['required', 'string', 'max:150'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
            'items.*.is_critical' => ['boolean'],
            'items.*.requires_photo_on_fail' => ['boolean'],
        ]);

        $template = DB::transaction(function () use ($data, $template) {
            $template ??= new InspectionTemplate;
            $template->fill(['name' => $data['name'], 'type' => $data['type'], 'vehicle_category_id' => $data['vehicle_category_id'] ?? null, 'is_active' => $data['is_active'] ?? true])->save();
            // Past inspections keep their own copy of labels, so items can be replaced safely.
            $template->items()->delete();
            foreach ($data['items'] as $i => $item) {
                $template->items()->create([
                    'label' => $item['label'], 'description' => $item['description'] ?? null,
                    'is_critical' => $item['is_critical'] ?? false, 'requires_photo_on_fail' => $item['requires_photo_on_fail'] ?? false, 'sort_order' => $i,
                ]);
            }

            return $template;
        });

        return new InspectionTemplateResource($template->load(['items', 'category']));
    }
}
