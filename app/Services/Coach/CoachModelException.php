<?php

namespace App\Services\Coach;

use RuntimeException;
use Throwable;

/**
 * A provider call failed. The message is for logs; reports only show a
 * generic notice so provider details never reach the user.
 */
class CoachModelException extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason = 'error', ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
