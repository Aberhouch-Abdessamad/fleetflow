<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Enums\TripStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Trip;
use App\Models\TripStatusHistory;
use App\Models\User;
use App\Support\Audit\AuditLogger;

/**
 * The only place a trip's status changes. Rejects invalid transitions and
 * records every change in the trip status history and the audit log.
 */
final class TripStateMachine
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @param  array<string, mixed>  $metadata */
    public function transition(Trip $trip, TripStatus $target, ?User $by, ?string $note = null, array $metadata = []): Trip
    {
        $from = $trip->status;

        if (! $from->canTransitionTo($target)) {
            throw new BusinessRuleException(
                "A trip cannot move from {$from->value} to {$target->value}.",
                'INVALID_STATUS_TRANSITION',
            );
        }

        $trip->status = $target;
        if ($note !== null && in_array($target, [TripStatus::Cancelled, TripStatus::Rejected, TripStatus::Delayed, TripStatus::Failed], true)) {
            $trip->status_reason = $note;
        }
        $trip->save();

        TripStatusHistory::query()->create([
            'trip_id' => $trip->id,
            'from_status' => $from->value,
            'to_status' => $target->value,
            'note' => $note,
            'metadata' => $metadata ?: null,
            'user_id' => $by?->id,
        ]);

        $this->audit->log('trip.status_changed', $trip, ['status' => $from->value], ['status' => $target->value], array_filter(['note' => $note]), actor: $by);

        return $trip;
    }

    /** Initial history entry for a new trip. */
    public function created(Trip $trip, ?User $by): void
    {
        TripStatusHistory::query()->create([
            'trip_id' => $trip->id, 'from_status' => null, 'to_status' => $trip->status->value, 'user_id' => $by?->id,
        ]);
    }
}
