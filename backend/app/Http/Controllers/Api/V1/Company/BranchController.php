<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\BranchRequest;
use App\Http\Resources\BranchResource;
use App\Models\Branch;
use App\Services\BranchService;
use App\Support\Http\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class BranchController extends Controller
{
    public function __construct(private readonly BranchService $branches)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Branch::class);

        $query = Branch::query()
            ->with('manager:id,name')
            ->withCount(['users', 'departments'])
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')));

        return BranchResource::collection(ListQuery::paginate(
            $query, $request,
            searchable: ['name', 'code', 'city'],
            sortable: ['name', 'code', 'city', 'created_at'],
            defaultSort: 'name',
        ));
    }

    public function store(BranchRequest $request): BranchResource
    {
        $this->authorize('create', Branch::class);

        return new BranchResource($this->branches->create($request->validated())->load('manager:id,name'));
    }

    public function show(Branch $branch): BranchResource
    {
        $this->authorize('view', $branch);

        return new BranchResource($branch->load('manager:id,name')->loadCount(['users', 'departments']));
    }

    public function update(BranchRequest $request, Branch $branch): BranchResource
    {
        $this->authorize('update', $branch);

        return new BranchResource($this->branches->update($branch, $request->validated())->load('manager:id,name'));
    }

    public function destroy(Branch $branch): Response
    {
        $this->authorize('delete', $branch);
        $this->branches->delete($branch);

        return response()->noContent();
    }
}
