<?php

declare(strict_types=1);

namespace App\Enums;

enum InspectionResult: string
{
    case Pass = 'PASS';
    case Fail = 'FAIL';
    case NotApplicable = 'NOT_APPLICABLE';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
