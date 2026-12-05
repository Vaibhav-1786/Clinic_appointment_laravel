<?php

namespace App\Listeners;

use App\Events\AppointmentStatusChanged;
use App\Services\Queue\OpdQueueService;

class SyncOpdQueueWithAppointment
{
    public function __construct(private readonly OpdQueueService $queue) {}

    public function handle(AppointmentStatusChanged $event): void
    {
        $this->queue->onAppointmentStatus($event->appointmentId, $event->from, $event->to, $event->actor);
    }
}
