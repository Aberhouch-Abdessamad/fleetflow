<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Fleet;

use App\Enums\VehicleStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Fleet\MileageRequest;
use App\Http\Requests\Fleet\StatusChangeRequest;
use App\Http\Requests\Fleet\VehicleRequest;
use App\Http\Resources\AttachmentResource;
use App\Http\Resources\OdometerReadingResource;
use App\Http\Resources\VehicleResource;
use App\Models\Vehicle;
use App\Rules\TenantRule;
use App\Services\AttachmentService;
use App\Services\FleetEligibilityService;
use App\Services\MileageService;
use App\Services\VehicleService;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class VehicleController extends Controller
{
    private const RELATIONS = ['category', 'branch:id,name', 'documents', 'photos'];

    public function __construct(
        private readonly VehicleService $vehicles,
        private readonly FleetEligibilityService $eligibility,
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Vehicle::class);

        $request->validate([
            'status' => ['nullable', Rule::enum(VehicleStatus::class)],
            'vehicle_category_id' => ['nullable', 'integer', TenantRule::exists('vehicle_categories')],
            'branch_id' => ['nullable', 'integer', TenantRule::exists('branches')],
            'fuel_type' => ['nullable', 'string', 'max:20'],
        ]);

        $query = Vehicle::query()
            ->with(self::RELATIONS)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('vehicle_category_id'), fn ($q, $id) => $q->where('vehicle_category_id', $id))
            ->when($request->query('branch_id'), fn ($q, $id) => $q->where('branch_id', $id))
            ->when($request->query('fuel_type'), fn ($q, $f) => $q->where('fuel_type', $f));

        return VehicleResource::collection(ListQuery::paginate(
            $query, $request,
            searchable: ['registration_number', 'name', 'brand', 'model', 'vin'],
            sortable: ['registration_number', 'name', 'current_mileage', 'status', 'created_at', 'manufacturing_year'],
            defaultSort: 'registration_number',
        ));
    }

    /** Counts per status for the list tabs. */
    public function summary(): JsonResponse
    {
        $this->authorize('viewAny', Vehicle::class);

        $counts = Vehicle::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return response()->json(['data' => collect(VehicleStatus::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($counts[$s->value] ?? 0)])]);
    }

    public function store(VehicleRequest $request): VehicleResource
    {
        $this->authorize('create', Vehicle::class);

        return new VehicleResource($this->vehicles->create($request->validated(), $request->user())->load(self::RELATIONS));
    }

    public function show(Vehicle $vehicle): VehicleResource
    {
        $this->authorize('view', $vehicle);

        return (new VehicleResource($vehicle->load(self::RELATIONS)))
            ->withBlockers($this->eligibility->vehicleAssignmentBlockers($vehicle));
    }

    public function update(VehicleRequest $request, Vehicle $vehicle): VehicleResource
    {
        $this->authorize('update', $vehicle);

        return new VehicleResource($this->vehicles->update($vehicle, $request->validated(), $request->user())->load(self::RELATIONS));
    }

    public function destroy(Request $request, Vehicle $vehicle): Response
    {
        $this->authorize('delete', $vehicle);
        $this->vehicles->delete($vehicle, $request->user());

        return response()->noContent();
    }

    public function changeStatus(StatusChangeRequest $request, Vehicle $vehicle): VehicleResource
    {
        $this->authorize('update', $vehicle);
        $target = VehicleStatus::tryFrom($request->validated('status'))
            ?? throw new BusinessRuleException('Unknown status.', 'INVALID_STATUS', ['status' => ['Unknown status.']]);

        $updated = $this->vehicles->changeStatus($vehicle, $target, $request->user(), $request->validated('reason'));

        return (new VehicleResource($updated->load(self::RELATIONS)))->withBlockers($this->eligibility->vehicleAssignmentBlockers($updated));
    }

    public function mileage(Request $request, Vehicle $vehicle): AnonymousResourceCollection
    {
        $this->authorize('view', $vehicle);

        return OdometerReadingResource::collection(
            $vehicle->odometerReadings()->with('recorder:id,name')->latest('recorded_at')->latest('id')->paginate(20)
        );
    }

    public function recordMileage(MileageRequest $request, Vehicle $vehicle, MileageService $mileage): OdometerReadingResource
    {
        $this->authorize('update', $vehicle);

        $at = $request->validated('recorded_at') ? Carbon::parse($request->validated('recorded_at')) : null;

        return new OdometerReadingResource($mileage->record($vehicle, (int) $request->validated('reading'), 'MANUAL', $request->user(), null, $at)->load('recorder:id,name'));
    }

    public function photos(Vehicle $vehicle): AnonymousResourceCollection
    {
        $this->authorize('view', $vehicle);

        return AttachmentResource::collection($vehicle->photos()->latest()->get());
    }

    public function uploadPhoto(Request $request, Vehicle $vehicle, AttachmentService $files): AttachmentResource
    {
        $this->authorize('update', $vehicle);
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192']]);

        if ($vehicle->photos()->count() >= 20) {
            throw new BusinessRuleException('A vehicle can have at most 20 photos.', 'TOO_MANY_PHOTOS');
        }

        return new AttachmentResource($files->store($vehicle, $request->file('photo'), 'photos', $request->user()));
    }
}
