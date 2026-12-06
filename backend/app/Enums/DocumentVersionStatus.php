<?php

declare(strict_types=1);

namespace App\Enums;

enum DocumentVersionStatus: string
{
    case PendingVerification = 'PENDING_VERIFICATION';
    case Verified = 'VERIFIED';
    case Rejected = 'REJECTED';
}
