<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Finance;

use App\Enums\ExpenseStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\ExpenseRequest;
use App\Http\Requests\ReasonRequest;
use App\Http\Resources\ExpenseResource;
use App\Models\Driver;
use App\Models\Expense;
use App\Services\AttachmentService;
use App\Services\Finance\ExpenseService;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    public const DETAIL = ['category', 'vehicle', 'driver', 'trip', 'fuelRecord', 'submitter:id,name', 'approver:id,name', 'payer:id,name', 'voider:id,name', 'correctionOf', 'correctedBy', 'history.user:id,name', 'receipts'];

    public function __construct(private readonly ExpenseService $expenses)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        if (! $user->can('viewAny', Expense::class) && ! $user->can('create', Expense::class)) {
            abort(403);
        }
        $request->validate([
            'status' => ['nullable', Rule::enum(ExpenseStatus::class)],
            'category_id' => ['nullable', 'integer'], 'vehicle_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
        ]);

        $query = Expense::query()->with(['category', 'vehicle', 'driver', 'submitter:id,name'])
            ->unless($user->can('viewAny', Expense::class), fn ($q) => $q->where('submitted_by', $user->id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('category_id'), fn ($q, $c) => $q->where('expense_category_id', $c))
            ->when($request->query('vehicle_id'), fn ($q, $v) => $q->where('vehicle_id', $v))
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('expense_date', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('expense_date', '<=', $d));

        return ExpenseResource::collection(ListQuery::paginate($query, $request, searchable: ['reference', 'description', 'vendor', 'invoice_number'], sortable: ['expense_date', 'amount', 'status', 'reference', 'created_at'], defaultSort: '-expense_date'));
    }

    public function show(Expense $expense): ExpenseResource
    {
        $this->authorize('view', $expense);

        return new ExpenseResource($expense->load(self::DETAIL));
    }

    public function store(ExpenseRequest $request): JsonResponse
    {
        $this->authorize('create', Expense::class);
        $data = $request->safe()->except(['receipts', 'reason']);

        // Drivers' own expenses are attributed to their driver profile.
        if (! $request->user()->can('viewAny', Expense::class)) {
            $driver = Driver::query()->where('user_id', $request->user()->id)->first();
            $data['driver_id'] = $driver?->id;
        }

        $expense = $this->expenses->submit($data, $request->user(), $request->file('receipts') ?? []);

        return (new ExpenseResource($expense->load(self::DETAIL)))->response()->setStatusCode(201);
    }

    public function update(ExpenseRequest $request, Expense $expense): ExpenseResource
    {
        $this->authorize('update', $expense);

        return new ExpenseResource($this->expenses->update($expense, $request->safe()->except(['receipts', 'reason', 'driver_id']), $request->user())->load(self::DETAIL));
    }

    public function addReceipts(Request $request, Expense $expense, AttachmentService $files): ExpenseResource
    {
        $this->authorize('update', $expense);
        $request->validate(['receipts' => ['required', 'array', 'max:6'], 'receipts.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192']]);
        foreach ($request->file('receipts') as $file) {
            $files->store($expense, $file, 'receipt', $request->user());
        }

        return new ExpenseResource($expense->load(self::DETAIL));
    }

    public function approve(Request $request, Expense $expense): ExpenseResource
    {
        $this->authorize('approve', $expense);
        $notes = $request->validate(['notes' => ['nullable', 'string', 'max:1000']])['notes'] ?? null;

        return new ExpenseResource($this->expenses->approve($expense, $request->user(), $notes)->load(self::DETAIL));
    }

    public function reject(ReasonRequest $request, Expense $expense): ExpenseResource
    {
        $this->authorize('approve', $expense);

        return new ExpenseResource($this->expenses->reject($expense, $request->user(), $request->validated('reason'))->load(self::DETAIL));
    }

    public function pay(Request $request, Expense $expense): ExpenseResource
    {
        $this->authorize('pay', $expense);
        $data = $request->validate([
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
        ]);

        return new ExpenseResource($this->expenses->markPaid($expense, $request->user(), $data['payment_reference'] ?? null, $data['payment_method'] ?? null)->load(self::DETAIL));
    }

    public function void(ReasonRequest $request, Expense $expense): ExpenseResource
    {
        $this->authorize('void', $expense);

        return new ExpenseResource($this->expenses->void($expense, $request->user(), $request->validated('reason'))->load(self::DETAIL));
    }

    public function correct(ExpenseRequest $request, Expense $expense): JsonResponse
    {
        $this->authorize('correct', $expense);
        $replacement = $this->expenses->correct($expense, $request->safe()->except(['receipts', 'reason']), $request->user(), $request->validated('reason'));

        return (new ExpenseResource($replacement->load(self::DETAIL)))->response()->setStatusCode(201);
    }

    /** Totals by status and category for a period. Voided and rejected are excluded from spend. */
    public function summary(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Expense::class);
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $to = isset($data['to']) ? Carbon::parse($data['to']) : today();
        $from = isset($data['from']) ? Carbon::parse($data['from']) : $to->copy()->startOfMonth();

        $base = Expense::query()
            ->whereDate('expense_date', '>=', $from->toDateString())
            ->whereDate('expense_date', '<=', $to->toDateString());

        $byStatus = (clone $base)->selectRaw('status, COUNT(*) as count, SUM(amount) as total')->groupBy('status')->get()
            ->mapWithKeys(fn ($r) => [$r->status instanceof ExpenseStatus ? $r->status->value : $r->status => ['count' => (int) $r->count, 'total' => round((float) $r->total, 2)]]);

        $byCategory = (clone $base)->whereIn('status', ExpenseStatus::countedValues())
            ->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->selectRaw('expense_categories.id, expense_categories.name, SUM(expenses.amount) as total, COUNT(*) as count')
            ->groupBy('expense_categories.id', 'expense_categories.name')->orderByDesc('total')->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'count' => (int) $r->count, 'total' => round((float) $r->total, 2)]);

        return response()->json(['data' => [
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'by_status' => $byStatus,
            'by_category' => $byCategory,
            'spend' => round((float) $byCategory->sum('total'), 2),
            'awaiting_approval' => Expense::query()->where('status', ExpenseStatus::Pending->value)->count(),
            'awaiting_payment' => Expense::query()->where('status', ExpenseStatus::Approved->value)->count(),
        ]]);
    }
}
