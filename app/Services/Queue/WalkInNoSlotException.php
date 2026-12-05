<?php

namespace App\Services\Queue;

use App\Services\Appointments\BookingException;

/** No bookable slot is left today for the chosen doctor. The receptionist must choose: another day (normal booking) or an explicitly unbooked walk-in. */
class WalkInNoSlotException extends BookingException
{
    public function __construct(string $message = 'No appointment slot is free today for this doctor.')
    {
        parent::__construct($message, self::CONFLICT);
    }
}
