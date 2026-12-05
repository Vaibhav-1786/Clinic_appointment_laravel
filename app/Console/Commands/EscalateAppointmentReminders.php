<?php

namespace App\Console\Commands;

use App\Services\Reminders\ReminderService;
use Illuminate\Console\Command;

/** Escalates unconfirmed UPCOMING reminders (patient reminder + reception task) and closes finished tasks. Idempotent. */
class EscalateAppointmentReminders extends Command
{
    protected $signature = 'reminders:escalate';
    protected $description = 'Escalate unconfirmed appointment reminders and close finished tasks';

    public function handle(ReminderService $reminders): int
    {
        $r = $reminders->escalateDue();
        $this->info("Escalated: {$r['escalated']}; closed: {$r['closed']}");

        return self::SUCCESS;
    }
}
