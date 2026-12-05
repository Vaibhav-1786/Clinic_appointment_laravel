<?php

namespace App\Console\Commands;

use App\Models\Appointment;
use App\Services\Appointments\BookingService;
use App\Services\Appointments\ClinicTime;
use App\Services\Reminders\ReminderService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Sends a reminder (in-app + e-mail) for CONFIRMED appointments starting within the next N hours
 * (config clinicconnect.appointments.reminder_hours_before, default 24). NEW in Milestone 4: the original
 * only had receptionist-side reminder escalation tasks, which are a separate module.
 *
 * Safe to run every few minutes and from several servers: the reminder is CLAIMED with a conditional UPDATE
 * (reminder_sent_at IS NULL), so exactly one process sends it. Rescheduling clears reminder_sent_at.
 */
class SendAppointmentReminders extends Command
{
    protected $signature = 'appointments:send-reminders';
    protected $description = 'Send reminders for confirmed appointments that start soon';

    public function handle(BookingService $booking, ReminderService $reminders): int
    {
        $now = ClinicTime::now();
        $default = (int) config('clinicconnect.appointments.reminder_hours_before', 24);
        // Milestone 8: a patient may choose their own lead time (notification settings); scan as far ahead as the longest allowed one.
        $until = $now->addHours(max($default, ...array_map('intval', (array) config('clinicconnect.reminders.lead_hour_choices', [24]))));
        $sent = 0;

        Appointment::query()->where('status', 'CONFIRMED')->whereNull('reminder_sent_at')
            ->whereDate('appointment_date', '>=', $now->toDateString())->whereDate('appointment_date', '<=', $until->toDateString())
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($now, $until, $booking, $reminders, $default, &$sent) {
                foreach ($rows as $a) {
                    $start = CarbonImmutable::parse($a->appointment_date->toDateString().' '.$a->appointment_time, ClinicTime::zone());
                    if ($start->lte($now) || $start->gt($until)) {
                        continue;
                    }
                    $userId = \App\Models\Patient::query()->whereKey($a->patient_id)->value('user_id');
                    $lead = ($userId ? $reminders->leadHoursFor((int) $userId) : null) ?? $default;
                    if ($start->gt($now->addHours($lead))) {
                        continue;                                      // this patient asked to be reminded later than the default
                    }
                    $claimed = Appointment::query()->whereKey($a->id)->where('status', 'CONFIRMED')->whereNull('reminder_sent_at')->update(['reminder_sent_at' => now()]);
                    if ($claimed === 1) {
                        $booking->recordReminderSent($a->refresh());
                        $sent++;
                    }
                }
            });

        $this->info("Reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
