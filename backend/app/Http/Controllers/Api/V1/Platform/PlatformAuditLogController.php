<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Support\Http\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PlatformAuditLogController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->hasPermissionTo(Permission::PlatformAuditLogsView->value), 403);

        $request->validate([
            'company_id' => ['nullable', 'integer'],
            'scope' => ['nullable', 'in:platform,tenant'],
            'action' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = AuditLog::query()
            ->with(['user:id,name,email', 'company:id,name'])
            ->when($request->query('company_id'), fn ($q, $id) => $q->where('company_id', $id))
            ->when($request->query('scope') === 'platform', fn ($q) => $q->whereNull('company_id'))
            ->when($request->query('scope') === 'tenant', fn ($q) => $q->whereNotNull('company_id'))
            ->when($request->query('action'), fn ($q, $a) => $q->where('action', 'like', addcslashes($a, '%_').'%'))
            ->when($request->query('from'), fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->where('created_at', '<=', \Illuminate\Support\Carbon::parse($d)->endOfDay()));

        return AuditLogResource::collection(ListQuery::paginate(
            $query, $request, searchable: ['action', 'ip_address'], sortable: ['created_at', 'action'],
        ));
    }
}
