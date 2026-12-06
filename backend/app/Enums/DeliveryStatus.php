<?php

declare(strict_types=1);

namespace App\Enums;

enum DeliveryStatus: string
{
    case Pending = 'PENDING';
    case Delivered = 'DELIVERED';
    case Failed = 'FAILED';
}
