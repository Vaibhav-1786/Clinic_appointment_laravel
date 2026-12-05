<?php

namespace App\Exceptions;

use RuntimeException;

/** A user-safe authentication failure. The message is shown to the user as-is. */
class LoginException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 401)
    {
        parent::__construct($message);
    }
}
