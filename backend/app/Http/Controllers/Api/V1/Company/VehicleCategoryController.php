<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Company;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\VehicleCategoryRequest;
use App\Http\Resources\VehicleCategoryResource;
use App\Models\VehicleCategory;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class VehicleCategoryController extends Controller
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', VehicleCategory::class);

        $query = VehicleCategory::query()
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')));

        return VehicleCategoryResource::collection(ListQuery::paginate(
            $query, $request, searchable: ['name', 'type'], sortable: ['name', 'type', 'created_at'], defaultSort: 'name',
        ));
    }

    public function options(): JsonResponse
    {
        return response()->json(['data' => [
            'types' => VehicleCategory::TYPES,
            'license_categories' => VehicleCategory::LICENSE_CATEGORIES,
        ]]);
    }

    public function store(VehicleCategoryRequest $request): VehicleCategoryResource
    {
        $this->authorize('create', VehicleCategory::class);

        $category = VehicleCategory::query()->create($request->validated());
        $this->audit->log('vehicle_category.created', $category, new: $category->only(['name', 'type', 'license_category']));

        return new VehicleCategoryResource($category);
    }

    public function show(VehicleCategory $vehicleCategory): VehicleCategoryResource
    {
        $this->authorize('view', $vehicleCategory);

        return new VehicleCategoryResource($vehicleCategory);
    }

    public function update(VehicleCategoryRequest $request, VehicleCategory $vehicleCategory): VehicleCategoryResource
    {
        $this->authorize('update', $vehicleCategory);

        $original = $vehicleCategory->getAttributes();
        $vehicleCategory->fill($request->validated())->save();
        $this->audit->logChanges('vehicle_category.updated', $vehicleCategory, $original);

        return new VehicleCategoryResource($vehicleCategory);
    }

    public function destroy(VehicleCategory $vehicleCategory): Response
    {
        $this->authorize('delete', $vehicleCategory);

        // Once vehicles exist (Phase 2), categories in use can only be deactivated.
        if (Schema::hasTable('vehicles') && DB::table('vehicles')->where('vehicle_category_id', $vehicleCategory->id)->exists()) {
            throw new BusinessRuleException('This category is used by vehicles. Deactivate it instead.', 'CATEGORY_IN_USE');
        }

        $this->audit->log('vehicle_category.deleted', $vehicleCategory, old: $vehicleCategory->only(['name', 'type']));
        $vehicleCategory->delete();

        return response()->noContent();
    }
}
