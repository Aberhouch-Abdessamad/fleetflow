<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Operations\CustomerAddressRequest;
use App\Http\Resources\CustomerAddressResource;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** The customer's own account and saved addresses. */
class PortalController extends Controller
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function account(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $company = $request->user()->company()->with('settings')->first();

        return response()->json(['data' => [
            'customer' => $customer->only(['id', 'name', 'company_name', 'email', 'phone', 'billing_address']),
            'provider' => [
                'name' => $company?->name,
                'email' => $company?->email,
                'phone' => $company?->phone,
                'has_logo' => $company?->logo_path !== null,
            ],
        ]]);
    }

    public function addresses(Request $request): AnonymousResourceCollection
    {
        return CustomerAddressResource::collection(
            CustomerAddress::query()->where('customer_id', $request->user()->customer_id)->orderByDesc('is_default')->orderBy('label')->get(),
        );
    }

    public function storeAddress(CustomerAddressRequest $request): JsonResponse
    {
        $customer = $this->customer($request);
        $address = DB::transaction(function () use ($request, $customer) {
            $address = new CustomerAddress($request->validated());
            $address->customer_id = $customer->id;
            $address->save();
            $this->singleDefault($address);

            return $address;
        });
        $this->audit->log('customer_portal.address_created', $address, new: $address->only(['label', 'address']));

        return (new CustomerAddressResource($address))->response()->setStatusCode(201);
    }

    public function updateAddress(CustomerAddressRequest $request, int $address): CustomerAddressResource
    {
        $model = CustomerAddress::query()->where('customer_id', $request->user()->customer_id)->findOrFail($address);
        $model->fill($request->validated())->save();
        $this->singleDefault($model);

        return new CustomerAddressResource($model);
    }

    public function destroyAddress(Request $request, int $address): Response
    {
        $model = CustomerAddress::query()->where('customer_id', $request->user()->customer_id)->findOrFail($address);
        $model->delete(); // orders keep their own copy of the address

        return response()->noContent();
    }

    private function customer(Request $request): Customer
    {
        return Customer::query()->findOrFail($request->user()->customer_id);
    }

    private function singleDefault(CustomerAddress $address): void
    {
        if ($address->is_default) {
            CustomerAddress::query()->where('customer_id', $address->customer_id)->whereKeyNot($address->id)->update(['is_default' => false]);
        }
    }
}
