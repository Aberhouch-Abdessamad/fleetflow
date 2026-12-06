<?php

declare(strict_types=1);

namespace App\Http\Requests\Finance;

use App\Enums\PaymentMethod;
use App\Http\Requests\ApiRequest;
use App\Models\Expense;
use App\Rules\TenantRule;
use Illuminate\Validation\Rule;

class ExpenseRequest extends ApiRequest
{
    /**
     * Deny submission up front for users who cannot create expenses, so the
     * response is 403 (authorization) rather than a misleading validation error.
     */
    public function authorize(): bool
    {
        $creating = $this->isMethod('post') && ! str_ends_with($this->path(), '/correct');

        if ($creating) {
            return (bool) $this->user()?->can('create', Expense::class);
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post') && ! str_ends_with($this->path(), '/correct');
        $req = $creating ? 'required' : 'sometimes';

        return [
            'expense_category_id' => [$req, 'integer', TenantRule::exists('expense_categories')],
            'vehicle_id' => ['nullable', 'integer', TenantRule::exists('vehicles')],
            'driver_id' => ['nullable', 'integer', TenantRule::exists('drivers')],
            'trip_id' => ['nullable', 'integer', TenantRule::exists('trips')],
            'amount' => [$req, 'numeric', 'gt:0', 'max:9999999'],
            'expense_date' => [$req, 'date', 'before_or_equal:today'],
            'description' => [$req, 'string', 'min:3', 'max:500'],
            'vendor' => ['nullable', 'string', 'max:150'],
            'invoice_number' => ['nullable', 'string', 'max:60'],
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'reason' => [str_ends_with($this->path(), '/correct') ? 'required' : 'prohibited', 'string', 'min:3', 'max:1000'],
            'receipts' => ['nullable', 'array', 'max:6'],
            'receipts.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
        ];
    }
}
