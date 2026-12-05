<?php

namespace App\Listeners;

use App\Events\AppointmentSlotFreed;
use App\Services\Appointments\WaitlistService;

class NotifyWaitlistForFreedSlot
{
    public function __construct(private readonly WaitlistService $waitlist) {}

    public function handle(AppointmentSlotFreed $event): void
    {
        $this->waitlist->notifyNext($event->doctorId, $event->clinicId, $event->date, $event->time);
    }
}
