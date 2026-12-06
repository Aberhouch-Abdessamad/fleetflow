<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Company;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Rules\TenantRule;
use App\Support\Http\ListQuery;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

class AuditLogController extends Controller
{
    public function index(Request $request, TenantContext $tenant): AnonymousResourceCollection
    {
        abort_unless($request->user()->hasPermissionTo(Permission::AuditLogsView->value), 403);

        $request->validate([
            'user_id' => ['nullable', 'integer', TenantRule::exists('users')],
            'action' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = AuditLog::query()
            // Explicit tenant filter: audit logs are not globally scoped.
            ->forCompany($tenant->requireCompanyId())
            // Platform-internal events (e.g. tenancy bypasses) are not shown to tenants.
            ->where('action', 'not like', 'tenancy.%')
            ->where('action', 'not like', 'platform.%')
            ->with('user:id,name,email')
            ->when($request->query('user_id'), fn ($q, $id) => $q->where('user_id', $id))
            ->when($request->query('action'), fn ($q, $a) => $q->where('action', 'like', addcslashes($a, '%_').'%'))
            ->when($request->query('from'), fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->where('created_at', '<=', Carbon::parse($d)->endOfDay()));

        return AuditLogResource::collection(ListQuery::paginate(
            $query, $request, searchable: ['action'], sortable: ['created_at', 'action'],
        ));
    }
}
