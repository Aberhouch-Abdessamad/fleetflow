<?php

declare(strict_types=1);

namespace App\Enums;

enum Priority: string
{
    case Low = 'LOW';
    case Normal = 'NORMAL';
    case High = 'HIGH';
    case Urgent = 'URGENT';
}
