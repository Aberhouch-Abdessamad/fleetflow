<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Operations;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operations\CustomerAddressRequest;
use App\Http\Requests\Operations\CustomerRequest;
use App\Http\Resources\CustomerAddressResource;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class CustomerController extends Controller
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Customer::class);

        $query = Customer::query()->withCount('orders')
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')));

        return CustomerResource::collection(ListQuery::paginate($query, $request, searchable: ['name', 'company_name', 'email', 'phone'], sortable: ['name', 'created_at'], defaultSort: 'name'));
    }

    public function store(CustomerRequest $request): CustomerResource
    {
        $this->authorize('create', Customer::class);
        $customer = Customer::query()->create($request->validated());
        $this->audit->log('customer.created', $customer, new: $customer->only(['name', 'email']));

        return new CustomerResource($customer->load('addresses'));
    }

    public function show(Customer $customer): CustomerResource
    {
        $this->authorize('view', $customer);

        return new CustomerResource($customer->load('addresses')->loadCount('orders'));
    }

    public function update(CustomerRequest $request, Customer $customer): CustomerResource
    {
        $this->authorize('update', $customer);
        $original = $customer->getAttributes();
        $customer->fill($request->validated())->save();
        $this->audit->logChanges('customer.updated', $customer, $original);

        return new CustomerResource($customer->load('addresses'));
    }

    public function destroy(Customer $customer): Response
    {
        $this->authorize('delete', $customer);
        if ($customer->orders()->exists()) {
            throw new BusinessRuleException('Customers with orders cannot be deleted. Deactivate them instead.', 'CUSTOMER_HAS_ORDERS');
        }
        $this->audit->log('customer.deleted', $customer, old: $customer->only(['name']));
        $customer->delete();

        return response()->noContent();
    }

    public function storeAddress(CustomerAddressRequest $request, Customer $customer): CustomerAddressResource
    {
        $this->authorize('update', $customer);

        return new CustomerAddressResource(DB::transaction(function () use ($request, $customer) {
            $address = new CustomerAddress($request->validated());
            $address->customer_id = $customer->id;
            $address->save();
            $this->ensureSingleDefault($address);

            return $address;
        }));
    }

    public function updateAddress(CustomerAddressRequest $request, CustomerAddress $address): CustomerAddressResource
    {
        $this->authorize('update', $address->customer);
        $address->fill($request->validated())->save();
        $this->ensureSingleDefault($address);

        return new CustomerAddressResource($address);
    }

    public function destroyAddress(CustomerAddress $address): Response
    {
        $this->authorize('update', $address->customer);
        $address->delete(); // orders keep their address snapshot

        return response()->noContent();
    }

    private function ensureSingleDefault(CustomerAddress $address): void
    {
        if ($address->is_default) {
            CustomerAddress::query()->where('customer_id', $address->customer_id)->whereKeyNot($address->id)->update(['is_default' => false]);
        }
    }
}
