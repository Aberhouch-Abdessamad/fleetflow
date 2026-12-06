<?php

declare(strict_types=1);

namespace App\Enums;

enum UserStatus: string
{
    /** Registered company contact waiting for company approval. */
    case Pending = 'PENDING';
    case Active = 'ACTIVE';
    case Inactive = 'INACTIVE';
}
