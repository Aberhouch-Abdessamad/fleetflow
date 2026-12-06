<?php

declare(strict_types=1);

namespace App\Exceptions;

use LogicException;

/**
 * Raised when code attempts to write tenant-owned data outside the current
 * tenant, or without any tenant context. This always indicates a bug or an
 * attack, so it is never shown to the client in detail.
 */
class TenantViolationException extends LogicException
{
}
