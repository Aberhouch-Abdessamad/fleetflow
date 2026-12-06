<?php

declare(strict_types=1);

namespace App\Enums;

enum DocumentStatus: string
{
    case Valid = 'VALID';
    case ExpiringSoon = 'EXPIRING_SOON';
    case Expired = 'EXPIRED';
    case PendingVerification = 'PENDING_VERIFICATION';
    case Rejected = 'REJECTED';

    /** Whether the document currently satisfies a mandatory requirement. */
    public function isUsable(): bool
    {
        return in_array($this, [self::Valid, self::ExpiringSoon], true);
    }
}
