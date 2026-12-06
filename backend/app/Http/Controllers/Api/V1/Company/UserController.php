<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Company;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\SyncPermissionsRequest;
use App\Http\Requests\Company\SyncRolesRequest;
use App\Http\Requests\Company\UserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Rules\TenantRule;
use App\Services\UserService;
use App\Support\Http\ListQuery;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * {user} is bound through the tenant-scoped binding in routes/api.php, so a
 * user from another company always resolves to 404.
 */
class UserController extends Controller
{
    private const RELATIONS = ['branch:id,name', 'department:id,name', 'roles', 'permissions'];

    public function __construct(private readonly UserService $users)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);

        $request->validate([
            'status' => ['nullable', Rule::enum(UserStatus::class)],
            'role' => ['nullable', Rule::in(array_map(fn (Role $r) => $r->value, Role::assignableByCompany()))],
            'branch_id' => ['nullable', 'integer', TenantRule::exists('branches')],
            'department_id' => ['nullable', 'integer', TenantRule::exists('departments')],
        ]);

        $query = User::query()
            ->forCurrentCompany()
            ->whereNull('customer_id') // customer portal accounts are listed on their customer
            ->with(self::RELATIONS)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('role'), fn ($q, $r) => $q->role($r))
            ->when($request->query('branch_id'), fn ($q, $id) => $q->where('branch_id', $id))
            ->when($request->query('department_id'), fn ($q, $id) => $q->where('department_id', $id));

        return UserResource::collection(ListQuery::paginate(
            $query, $request,
            searchable: ['name', 'email', 'phone', 'job_title'],
            sortable: ['name', 'email', 'created_at', 'last_login_at', 'status'],
            defaultSort: 'name',
        ));
    }

    public function store(UserRequest $request, TenantContext $tenant): UserResource
    {
        $this->authorize('create', User::class);

        $user = $this->users->create($tenant->requireCompanyId(), $request->userData(), $request->roles(), $request->user());

        return new UserResource($user->load(self::RELATIONS));
    }

    public function show(User $user): UserResource
    {
        $this->authorize('view', $user);

        return new UserResource($user->load(self::RELATIONS));
    }

    public function update(UserRequest $request, User $user): UserResource
    {
        $this->authorize('update', $user);

        return new UserResource($this->users->update($user, $request->userData(), $request->user())->load(self::RELATIONS));
    }

    public function activate(Request $request, User $user): UserResource
    {
        $this->authorize('activate', $user);

        return new UserResource($this->users->activate($user, $request->user())->load(self::RELATIONS));
    }

    public function deactivate(Request $request, User $user): UserResource
    {
        $this->authorize('deactivate', $user);

        return new UserResource($this->users->deactivate($user, $request->user())->load(self::RELATIONS));
    }

    public function syncRoles(SyncRolesRequest $request, User $user): UserResource
    {
        $this->authorize('assignRoles', $user);

        return new UserResource($this->users->syncRoles($user, $request->validated('roles'), $request->user())->load(self::RELATIONS));
    }

    public function syncPermissions(SyncPermissionsRequest $request, User $user): UserResource
    {
        $this->authorize('assignRoles', $user);

        return new UserResource($this->users->syncDirectPermissions($user, $request->validated('permissions'), $request->user())->load(self::RELATIONS));
    }

    public function sendPasswordReset(Request $request, User $user): JsonResponse
    {
        $this->authorize('resetPassword', $user);
        $this->users->sendPasswordReset($user, $request->user());

        return response()->json(['message' => "A password reset link has been sent to {$user->email}."]);
    }
}
