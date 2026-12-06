<?php

declare(strict_types=1);

namespace App\Enums;

enum AssignmentStatus: string
{
    case Pending = 'PENDING';
    case Accepted = 'ACCEPTED';
    case Rejected = 'REJECTED';
    case Superseded = 'SUPERSEDED';
    case Cancelled = 'CANCELLED';
}
