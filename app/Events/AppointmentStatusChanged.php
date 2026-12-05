<?php

namespace App\Events;

use App\Models\User;

/**
 * Fired SYNCHRONOUSLY, inside the booking transaction, whenever an appointment status changes (BookingService only).
 * The OPD queue listens so that queue state can never drift from appointment state, whichever screen made the change;
 * if the listener fails, the appointment change is rolled back with it.
 */
final class AppointmentStatusChanged
{
    public function __construct(
        public readonly int $appointmentId,
        public readonly string $from,
        public readonly string $to,
        public readonly ?User $actor,
    ) {}
}
