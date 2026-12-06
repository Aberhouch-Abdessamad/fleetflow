<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Fleet;

use App\Enums\DriverStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Fleet\DriverRequest;
use App\Http\Requests\Fleet\StatusChangeRequest;
use App\Http\Resources\AttachmentResource;
use App\Http\Resources\DriverResource;
use App\Models\Driver;
use App\Rules\TenantRule;
use App\Services\AttachmentService;
use App\Services\DriverService;
use App\Services\FleetEligibilityService;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class DriverController extends Controller
{
    private const RELATIONS = ['branch:id,name', 'user', 'photo'];

    public function __construct(
        private readonly DriverService $drivers,
        private readonly FleetEligibilityService $eligibility,
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Driver::class);

        $request->validate([
            'status' => ['nullable', Rule::enum(DriverStatus::class)],
            'branch_id' => ['nullable', 'integer', TenantRule::exists('branches')],
            'approved' => ['nullable', 'boolean'],
            'license_expiring_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $query = Driver::query()
            ->with(self::RELATIONS)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('branch_id'), fn ($q, $id) => $q->where('branch_id', $id))
            ->when($request->has('approved'), fn ($q) => $request->boolean('approved') ? $q->whereNotNull('approved_at') : $q->whereNull('approved_at'))
            ->when($request->query('license_expiring_days'), fn ($q, $d) => $q->whereDate('license_expiry', '<=', now()->addDays((int) $d)));

        return DriverResource::collection(ListQuery::paginate(
            $query, $request,
            searchable: ['full_name', 'phone', 'email', 'license_number', 'employee_number'],
            sortable: ['full_name', 'license_expiry', 'status', 'created_at'],
            defaultSort: 'full_name',
        ));
    }

    public function summary(): JsonResponse
    {
        $this->authorize('viewAny', Driver::class);
        $counts = Driver::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return response()->json(['data' => collect(DriverStatus::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($counts[$s->value] ?? 0)])
            ->put('PENDING_APPROVAL', Driver::query()->whereNull('approved_at')->count())]);
    }

    public function store(DriverRequest $request): DriverResource
    {
        $this->authorize('create', Driver::class);

        return new DriverResource($this->drivers->create($request->driverData(), $request->account(), $request->user())->load(self::RELATIONS));
    }

    public function show(Driver $driver): DriverResource
    {
        $this->authorize('view', $driver);

        return (new DriverResource($driver->load(self::RELATIONS)))->withBlockers(
            $driver->isApproved() ? $this->eligibility->driverAssignmentBlockers($driver) : $this->eligibility->driverApprovalBlockers($driver)
        );
    }

    public function update(DriverRequest $request, Driver $driver): DriverResource
    {
        $this->authorize('update', $driver);

        return new DriverResource($this->drivers->update($driver, $request->validated(), $request->user())->load(self::RELATIONS));
    }

    public function destroy(Request $request, Driver $driver): Response
    {
        $this->authorize('delete', $driver);
        $this->drivers->delete($driver, $request->user());

        return response()->noContent();
    }

    public function approve(Request $request, Driver $driver): DriverResource
    {
        $this->authorize('update', $driver);
        $approved = $this->drivers->approve($driver, $request->user());

        return (new DriverResource($approved->load(self::RELATIONS)))->withBlockers($this->eligibility->driverAssignmentBlockers($approved));
    }

    public function changeStatus(StatusChangeRequest $request, Driver $driver): DriverResource
    {
        $this->authorize('update', $driver);
        $target = DriverStatus::tryFrom($request->validated('status'))
            ?? throw new BusinessRuleException('Unknown status.', 'INVALID_STATUS', ['status' => ['Unknown status.']]);

        $updated = $this->drivers->changeStatus($driver, $target, $request->user(), $request->validated('reason'));

        return (new DriverResource($updated->load(self::RELATIONS)))->withBlockers($this->eligibility->driverAssignmentBlockers($updated));
    }

    public function linkAccount(Request $request, Driver $driver): DriverResource
    {
        $this->authorize('update', $driver);
        $data = $request->validate([
            'mode' => ['required', Rule::in(['invite', 'link'])],
            'user_id' => ['required_if:mode,link', 'nullable', 'integer', TenantRule::exists('users')],
        ]);

        $this->drivers->attachAccount($driver, ['mode' => $data['mode'], 'user_id' => $data['user_id'] ?? null], $request->user());

        return new DriverResource($driver->refresh()->load(self::RELATIONS));
    }

    public function uploadPhoto(Request $request, Driver $driver, AttachmentService $files): AttachmentResource
    {
        $this->authorize('update', $driver);
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096']]);

        $old = $driver->photo;
        $attachment = $files->store($driver, $request->file('photo'), 'profile_photo', $request->user());
        if ($old) {
            $files->delete($old);
        }

        return new AttachmentResource($attachment);
    }
}
