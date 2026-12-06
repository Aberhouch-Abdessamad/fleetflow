<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Expense */
class ExpenseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'amount' => (float) $this->amount,
            'currency' => $this->currency,
            'expense_date' => $this->expense_date?->toDateString(),
            'description' => $this->description,
            'vendor' => $this->vendor,
            'invoice_number' => $this->invoice_number,
            'payment_method' => $this->payment_method?->value,
            'is_system' => $this->isSystemGenerated(),
            'category' => $this->whenLoaded('category', fn () => $this->category?->only(['id', 'name', 'code'])),
            'vehicle' => $this->whenLoaded('vehicle', fn () => $this->vehicle?->only(['id', 'registration_number'])),
            'driver' => $this->whenLoaded('driver', fn () => $this->driver?->only(['id', 'full_name'])),
            'trip' => $this->whenLoaded('trip', fn () => $this->trip?->only(['id', 'reference'])),
            'fuel_record' => $this->whenLoaded('fuelRecord', fn () => $this->fuelRecord?->only(['id', 'reference'])),
            'maintenance_record_id' => $this->maintenance_record_id,
            'submitted_by' => $this->whenLoaded('submitter', fn () => $this->submitter?->only(['id', 'name'])),
            'approved_by' => $this->whenLoaded('approver', fn () => $this->approver?->only(['id', 'name'])),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
            'paid_by' => $this->whenLoaded('payer', fn () => $this->payer?->only(['id', 'name'])),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'payment_reference' => $this->payment_reference,
            'voided_by' => $this->whenLoaded('voider', fn () => $this->voider?->only(['id', 'name'])),
            'voided_at' => $this->voided_at?->toIso8601String(),
            'void_reason' => $this->void_reason,
            'correction_of' => $this->whenLoaded('correctionOf', fn () => $this->correctionOf?->only(['id', 'reference'])),
            'corrected_by' => $this->whenLoaded('correctedBy', fn () => $this->correctedBy?->only(['id', 'reference'])),
            'history' => $this->whenLoaded('history', fn () => $this->history->map(fn ($h) => [
                'id' => $h->id, 'from' => $h->from_status, 'to' => $h->to_status, 'notes' => $h->notes,
                'user' => $h->user?->only(['id', 'name']), 'at' => $h->created_at?->toIso8601String(),
            ])),
            'receipts' => AttachmentResource::collection($this->whenLoaded('receipts')),
            'can' => $user ? [
                'update' => $user->can('update', $this->resource),
                'approve' => $user->can('approve', $this->resource) && $this->submitted_by !== $user->id,
                'pay' => $user->can('pay', $this->resource) && $this->submitted_by !== $user->id,
                'void' => $user->can('void', $this->resource),
                'correct' => $user->can('correct', $this->resource),
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
