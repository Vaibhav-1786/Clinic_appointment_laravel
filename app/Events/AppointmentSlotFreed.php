<?php

namespace App\Events;

/** Fired (after the database transaction has finished) whenever a slot becomes free again. */
final class AppointmentSlotFreed
{
    public function __construct(
        public readonly int $doctorId,
        public readonly int $clinicId,
        public readonly string $date,   // Y-m-d
        public readonly string $time,   // HH:MM[:SS]
    ) {}
}
