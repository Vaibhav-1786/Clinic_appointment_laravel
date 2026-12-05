<?php

namespace App\Services\Appointments;

use RuntimeException;

/** A business-rule failure with a message that is safe and useful to show to the user. */
class BookingException extends RuntimeException
{
    public const CONFLICT = 409;
    public const INVALID = 422;
    public const FORBIDDEN = 403;
    public const NOT_FOUND = 404;

    public function __construct(string $message, public readonly int $status = self::INVALID)
    {
        parent::__construct($message);
    }

    public static function conflict(string $message = 'That time slot is no longer available. Please pick another time.'): self
    {
        return new self($message, self::CONFLICT);
    }
}
