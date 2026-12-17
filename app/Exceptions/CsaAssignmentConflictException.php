<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a CSA assignment cannot be saved because it conflicts with an
 * existing assignment in the same billing cycle (the zone is held by another
 * CSA, or the CSA is already assigned). The message is safe to show to users.
 */
class CsaAssignmentConflictException extends RuntimeException
{
}

// TODO: None
