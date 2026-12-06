<?php

declare(strict_types=1);

namespace App\Enums;

enum StopStatus: string
{
    case Pending = 'PENDING';
    case Arrived = 'ARRIVED';
    case Completed = 'COMPLETED';
    case Skipped = 'SKIPPED';
}
