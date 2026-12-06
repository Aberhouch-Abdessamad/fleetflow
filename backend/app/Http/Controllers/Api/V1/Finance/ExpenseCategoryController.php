<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Finance;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\ExpenseCategory;
use App\Rules\TenantRule;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpenseCategoryController extends Controller
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $categories = ExpenseCategory::query()
            ->when(! $request->boolean('all'), fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->get(['id', 'name', 'code', 'is_active']);

        return response()->json(['data' => $categories]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('manage', ExpenseCategory::class);
        $data = $request->validate(['name' => ['required', 'string', 'max:80', TenantRule::unique('expense_categories', 'name')]]);
        $category = ExpenseCategory::query()->create(['name' => $data['name'], 'is_active' => true]);
        $this->audit->log('expense_category.created', $category, new: $data);

        return response()->json(['data' => $category->only(['id', 'name', 'code', 'is_active'])], 201);
    }

    public function update(Request $request, ExpenseCategory $expenseCategory): JsonResponse
    {
        $this->authorize('manage', $expenseCategory);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80', TenantRule::unique('expense_categories', 'name')->ignore($expenseCategory->id)],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if ($expenseCategory->code !== null && ($data['is_active'] ?? true) === false) {
            throw new BusinessRuleException('System categories are used by automated workflows and stay active.', 'SYSTEM_CATEGORY');
        }

        $original = $expenseCategory->getAttributes();
        $expenseCategory->fill($data)->save();
        $this->audit->logChanges('expense_category.updated', $expenseCategory, $original);

        return response()->json(['data' => $expenseCategory->only(['id', 'name', 'code', 'is_active'])]);
    }
}
