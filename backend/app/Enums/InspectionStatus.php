<?php

declare(strict_types=1);

namespace App\Enums;

enum InspectionStatus: string
{
    /** Every item passed or was not applicable. */
    case Passed = 'PASSED';
    /** Only non-critical items failed: the vehicle may run, a manager should review. */
    case NeedsReview = 'NEEDS_REVIEW';
    /** A critical item failed: trip start is blocked and the vehicle is taken out of service. */
    case Failed = 'FAILED';
    /** A manager reviewed a NEEDS_REVIEW inspection. */
    case Reviewed = 'REVIEWED';

    public function allowsOperation(): bool
    {
        return $this !== self::Failed;
    }
}
