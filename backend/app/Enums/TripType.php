<?php

declare(strict_types=1);

namespace App\Enums;

enum TripType: string
{
    case Delivery = 'DELIVERY';
    case Pickup = 'PICKUP';
    case Transfer = 'TRANSFER';
    case Service = 'SERVICE';
}
