<?php

namespace App\Services\Appointments;

use App\Models\Appointment;

/** Booking IDs like APT-7KQ3M9XD. Unambiguous alphabet (no 0/O/1/I/L). Legacy rows use APT-L000123. */
class AppointmentCodeGenerator
{
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function generate(): string
    {
        for ($i = 0; $i < 10; $i++) {
            $code = 'APT-';
            for ($j = 0; $j < 8; $j++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            if (! Appointment::query()->where('booking_code', $code)->exists()) {
                return $code;                 // the UNIQUE index is the real guarantee; this just avoids a needless retry
            }
        }

        throw new BookingException('Could not allocate a booking ID. Please try again.', 503);
    }
}
