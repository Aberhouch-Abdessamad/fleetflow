<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\TrackingAlert;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

class TrackingAlertRaised implements ShouldBroadcast
{
    use Dispatchable;

    public function __construct(public readonly TrackingAlert $alert)
    {
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("company.{$this->alert->company_id}.tracking")];
    }

    public function broadcastAs(): string
    {
        return 'alert.raised';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['id' => $this->alert->id, 'type' => $this->alert->type->value, 'message' => $this->alert->message, 'trip_id' => $this->alert->trip_id, 'is_demo' => $this->alert->is_demo];
    }
}
