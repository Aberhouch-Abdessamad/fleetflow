<?php

declare(strict_types=1);

namespace App\Enums;

enum IncidentType: string
{
    case Accident = 'ACCIDENT';
    case Breakdown = 'BREAKDOWN';
    case Damage = 'DAMAGE';
    case Delay = 'DELAY';
    case Theft = 'THEFT';
    case Other = 'OTHER';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
