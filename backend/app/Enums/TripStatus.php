<?php

declare(strict_types=1);

namespace App\Enums;

/** Trip lifecycle. Every change goes through TripStateMachine. */
enum TripStatus: string
{
    case Draft = 'DRAFT';
    case Scheduled = 'SCHEDULED';
    case Assigned = 'ASSIGNED';
    case Accepted = 'ACCEPTED';
    case InProgress = 'IN_PROGRESS';
    case Delayed = 'DELAYED';
    case Completed = 'COMPLETED';
    case Cancelled = 'CANCELLED';
    case Rejected = 'REJECTED';
    case Failed = 'FAILED';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Scheduled, self::Cancelled],
            self::Scheduled => [self::Draft, self::Assigned, self::Cancelled],
            self::Assigned => [self::Accepted, self::Rejected, self::Assigned, self::Scheduled, self::Cancelled],
            self::Rejected => [self::Assigned, self::Scheduled, self::Cancelled],
            self::Accepted => [self::InProgress, self::Assigned, self::Scheduled, self::Cancelled],
            self::InProgress => [self::Delayed, self::Completed, self::Failed],
            self::Delayed => [self::InProgress, self::Completed, self::Failed],
            self::Completed, self::Cancelled, self::Failed => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /** Trips that occupy their driver and vehicle (used for overlap checks). */
    /** @return list<self> */
    public static function occupying(): array
    {
        return [self::Assigned, self::Accepted, self::InProgress, self::Delayed];
    }

    /** @return list<string> */
    public static function occupyingValues(): array
    {
        return array_map(fn (self $s) => $s->value, self::occupying());
    }

    public function isRunning(): bool
    {
        return in_array($this, [self::InProgress, self::Delayed], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled, self::Failed], true);
    }

    /** Route, schedule and orders may only change before the trip starts. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Scheduled, self::Assigned, self::Accepted, self::Rejected], true);
    }
}
