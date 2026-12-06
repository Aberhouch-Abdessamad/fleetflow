<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\DepartmentRequest;
use App\Http\Resources\DepartmentResource;
use App\Models\Department;
use App\Rules\TenantRule;
use App\Services\DepartmentService;
use App\Support\Http\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DepartmentController extends Controller
{
    public function __construct(private readonly DepartmentService $departments)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Department::class);
        $request->validate(['branch_id' => ['nullable', 'integer', TenantRule::exists('branches')]]);

        $query = Department::query()
            ->with('branch:id,name')
            ->withCount('users')
            ->when($request->query('branch_id'), fn ($q, $id) => $q->where('branch_id', $id))
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')));

        return DepartmentResource::collection(ListQuery::paginate(
            $query, $request,
            searchable: ['name', 'code'],
            sortable: ['name', 'code', 'created_at'],
            defaultSort: 'name',
        ));
    }

    public function store(DepartmentRequest $request): DepartmentResource
    {
        $this->authorize('create', Department::class);

        return new DepartmentResource($this->departments->create($request->validated())->load('branch:id,name'));
    }

    public function show(Department $department): DepartmentResource
    {
        $this->authorize('view', $department);

        return new DepartmentResource($department->load('branch:id,name')->loadCount('users'));
    }

    public function update(DepartmentRequest $request, Department $department): DepartmentResource
    {
        $this->authorize('update', $department);

        return new DepartmentResource($this->departments->update($department, $request->validated())->load('branch:id,name'));
    }

    public function destroy(Department $department): Response
    {
        $this->authorize('delete', $department);
        $this->departments->delete($department);

        return response()->noContent();
    }
}
