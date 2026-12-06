<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Company;

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoleController extends Controller
{
    /** Roles a company may assign, with their default permissions. */
    public function roles(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo(Permission::RolesView->value)
            || $request->user()->hasPermissionTo(Permission::UsersView->value), 403);

        return response()->json(['data' => array_map(fn (Role $role) => [
            'name' => $role->value,
            'label' => $role->label(),
            'description' => $role->description(),
            'permissions' => Permission::values($role->permissions()),
        ], Role::assignableByCompany())]);
    }

    /** Every tenant permission, grouped by module. */
    public function permissions(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo(Permission::RolesView->value)
            || $request->user()->hasPermissionTo(Permission::UsersView->value), 403);

        $groups = collect(Permission::tenant())
            ->groupBy(fn (Permission $p) => $p->group())
            ->map(fn ($items, $group) => [
                'group' => $group,
                'permissions' => $items->map(fn (Permission $p) => $p->value)->values(),
            ])
            ->values();

        return response()->json(['data' => $groups]);
    }
}
