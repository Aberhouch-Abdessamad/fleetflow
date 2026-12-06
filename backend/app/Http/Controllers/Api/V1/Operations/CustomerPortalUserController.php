<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Operations;

use App\Enums\UserStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Staff management of a customer's portal accounts (from the customer page). */
class CustomerPortalUserController extends Controller
{
    public function __construct(private readonly UserService $users)
    {
    }

    public function index(Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

        return response()->json(['data' => $this->rows($customer)]);
    }

    public function store(Request $request, Customer $customer): JsonResponse
    {
        $this->authorize('update', $customer);
        if (! $customer->is_active) {
            throw new BusinessRuleException('Activate the customer before inviting portal users.', 'CUSTOMER_INACTIVE');
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:191', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:40'],
            'job_title' => ['nullable', 'string', 'max:100'],
        ]);

        $this->users->createCustomerUser($customer, $data, $request->user());

        return response()->json(['data' => $this->rows($customer)], 201);
    }

    public function update(Request $request, Customer $customer, int $portalUser): JsonResponse
    {
        $this->authorize('update', $customer);
        $data = $request->validate(['action' => ['required', Rule::in(['activate', 'deactivate', 'resend_invite'])]]);
        $model = $this->portalUser($customer, $portalUser);

        match ($data['action']) {
            'activate' => $this->users->activate($model, $request->user()),
            'deactivate' => $this->users->deactivate($model, $request->user()),
            'resend_invite' => $this->users->sendPasswordReset($model, $request->user()),
        };

        return response()->json(['data' => $this->rows($customer)]);
    }

    private function portalUser(Customer $customer, int $id): User
    {
        /** @var User */
        return User::query()->forCurrentCompany()->where('customer_id', $customer->id)->findOrFail($id);
    }

    /** @return list<array<string, mixed>> */
    private function rows(Customer $customer): array
    {
        return User::query()->forCurrentCompany()->where('customer_id', $customer->id)->orderBy('name')->get()
            ->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'job_title' => $u->job_title,
                'status' => $u->status->value, 'is_active' => $u->status === UserStatus::Active,
                'last_login_at' => $u->last_login_at?->toIso8601String(), 'created_at' => $u->created_at?->toIso8601String(),
            ])->all();
    }
}
