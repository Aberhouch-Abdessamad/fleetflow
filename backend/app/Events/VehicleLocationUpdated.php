<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\TrackingLocation;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/** Pushed to the company's private tracking channel (Laravel Reverb). */
class VehicleLocationUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public readonly TrackingLocation $location)
    {
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("company.{$this->location->company_id}.tracking")];
    }

    public function broadcastAs(): string
    {
        return 'location.updated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        $l = $this->location;

        return [
            'trip_id' => $l->trip_id, 'vehicle_id' => $l->vehicle_id, 'driver_id' => $l->driver_id,
            'latitude' => $l->latitude, 'longitude' => $l->longitude, 'speed_kmh' => $l->speed_kmh,
            'heading' => $l->heading, 'accuracy_m' => $l->accuracy_m,
            'recorded_at' => $l->recorded_at->toIso8601String(), 'is_demo' => $l->is_demo,
        ];
    }
}
