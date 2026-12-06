<?php

declare(strict_types=1);

namespace App\Enums;

enum InspectionType: string
{
    case PreTrip = 'PRE_TRIP';
    case PostTrip = 'POST_TRIP';
    case Routine = 'ROUTINE';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
