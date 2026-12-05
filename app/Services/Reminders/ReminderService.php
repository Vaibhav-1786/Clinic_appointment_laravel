<?php

namespace App\Services\Reminders;

use App\Models\Appointment;
use App\Models\AppointmentReminder;
use App\Models\AppointmentStatusHistory;
use App\Models\NotificationDelivery;
use App\Models\NotificationUserSetting;
use App\Models\User;
use App\Services\Appointments\BookingException;
use App\Services\Appointments\ClinicTime;
use App\Services\AuditLogger;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Notifications\StaffNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

/**
 * Reminder bookkeeping and escalation on top of the EXISTING reminder infrastructure (appointments:send-reminders still sends the
 * UPCOMING reminder; AppointmentNotifier still sends the confirmation). This class adds, per appointment:
 *
 *   CONFIRMATION -> UPCOMING -> (not confirmed in time?) -> ESCALATION  -> final status recorded
 *
 *  - one row per appointment/kind/cycle (UNIQUE) - a reminder cannot be created twice, and a deliveries UNIQUE key stops a second send;
 *  - the status is derived from the real per-channel deliveries (see NotificationDispatcher): SENT only when something actually went out;
 *  - the patient CONFIRMS attendance explicitly (acknowledge); reading a notification is not a confirmation;
 *  - escalation = one extra reminder to the patient + an OPEN follow-up task for reception. It never cancels or changes the appointment;
 *  - when the appointment is no longer CONFIRMED the open task is closed automatically with the final status recorded.
 */
class ReminderService
{
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
        private readonly StaffNotifier $staff,
        private readonly AuditLogger $audit,
    ) {}

    /** 1 + number of reschedulings: a moved appointment legitimately gets a new reminder cycle. */
    public function cycle(Appointment $a): int
    {
        return 1 + AppointmentStatusHistory::query()->where('appointment_id', $a->id)->where('event', 'RESCHEDULED')->count();
    }

    /** @return array{0:AppointmentReminder,1:bool} the row for (appointment, kind, current cycle) and whether this call created it */
    public function claim(Appointment $a, string $kind, ?CarbonImmutable $dueAt = null): array
    {
        $cycle = $this->cycle($a);
        $existing = AppointmentReminder::query()->where('appointment_id', $a->id)->where('kind', $kind)->where('cycle', $cycle)->first();
        if ($existing) {
            return [$existing, false];
        }
        $r = new AppointmentReminder;
        $r->forceFill(['appointment_id' => $a->id, 'clinic_id' => $a->clinic_id, 'patient_id' => $a->patient_id, 'kind' => $kind, 'cycle' => $cycle, 'status' => 'PENDING', 'due_at' => $dueAt?->utc()->toDateTimeString()]);
        try {
            $r->save();
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return [AppointmentReminder::query()->where('appointment_id', $a->id)->where('kind', $kind)->where('cycle', $cycle)->firstOrFail(), false];
            }
            throw $e;
        }

        return [$r->refresh(), true];
    }

    /** Derive the reminder's status from its real deliveries. */
    public function refreshStatus(int $reminderId): void
    {
        $r = AppointmentReminder::query()->find($reminderId);
        if (! $r) {
            return;
        }
        $rows = NotificationDelivery::query()->where('subject_type', 'reminder')->where('subject_id', $r->id)->get(['status', 'skip_reason', 'sent_at']);
        if ($rows->isEmpty()) {
            return;
        }
        $status = NotificationDispatcher::combine($rows->pluck('status'));
        $attrs = ['status' => $status];
        if ($status === 'SENT') {
            $attrs['sent_at'] = $rows->where('status', 'SENT')->min('sent_at') ?: now();
        }
        if ($status === 'SKIPPED') {
            $attrs['skip_reason'] = $rows->pluck('skip_reason')->filter()->first();
        }
        $r->forceFill($attrs)->save();
    }

    // ---- patient acknowledgement -----------------------------------------------------------------------------------

    /** The patient confirms they will attend. Resolves an open escalation task. @return int number of reminder rows confirmed */
    public function acknowledge(Appointment $a, User $actor): int
    {
        if ($a->status !== 'CONFIRMED') {
            throw BookingException::conflict('Only an upcoming confirmed appointment can be confirmed.');
        }
        $n = 0;
        AppointmentReminder::query()->where('appointment_id', $a->id)->where('cycle', $this->cycle($a))->whereNull('acknowledged_at')->get()->each(function ($r) use (&$n) {
            $attrs = ['acknowledged_at' => now()];
            if ($r->kind === 'ESCALATION' && in_array($r->task_status, ['OPEN', 'CALLED'], true)) {
                $attrs += ['task_status' => 'RESOLVED', 'task_note' => 'Confirmed by the patient', 'resolved_at' => now()];
            }
            $r->forceFill($attrs)->save();
            $n++;
        });
        if ($n === 0) {                                  // nothing was sent yet: still record the confirmation on a CONFIRMATION row
            [$r] = $this->claim($a, 'CONFIRMATION');
            $r->forceFill(['acknowledged_at' => now()])->save();
            $n = 1;
        }
        $this->audit->log($actor->id, $actor->role, 'APPOINTMENT_ATTENDANCE_CONFIRMED', "Appt #{$a->id} confirmed by the patient", $a->clinic_id);

        return $n;
    }

    // ---- escalation ----------------------------------------------------------------------------------------------------

    /** Scheduler entry point. Idempotent: safe to run every few minutes on several servers. @return array{escalated:int,closed:int} */
    public function escalateDue(): array
    {
        $now = ClinicTime::now();
        $base = (int) config('clinicconnect.reminders.escalate_hours_before', 6);
        $escalated = 0;

        Appointment::query()->where('status', 'CONFIRMED')->whereDate('appointment_date', '>=', $now->toDateString())->whereDate('appointment_date', '<=', $now->addHours($base * 2)->toDateString())
            ->orderBy('id')->chunkById(200, function ($rows) use ($now, $base, &$escalated) {
                foreach ($rows as $a) {
                    $start = CarbonImmutable::parse($a->appointment_date->toDateString().' '.$a->appointment_time, ClinicTime::zone());
                    if ($start->lte($now)) {
                        continue;
                    }
                    if ($start->gt($now->addHours($base))) {
                        continue;
                    }
                    $cycle = $this->cycle($a);
                    $upcoming = AppointmentReminder::query()->where('appointment_id', $a->id)->where('kind', 'UPCOMING')->where('cycle', $cycle)->first();
                    $confirmation = AppointmentReminder::query()->where('appointment_id', $a->id)->where('kind', 'CONFIRMATION')->where('cycle', $cycle)->first();
                    // Only escalate something that was really sent, long enough ago for the patient to react, and is still unconfirmed.
                    if (! $upcoming || ! in_array($upcoming->status, ['SENT', 'QUEUED'], true) || $upcoming->acknowledged_at || $confirmation?->acknowledged_at) {
                        continue;
                    }
                    if ($upcoming->sent_at && $upcoming->sent_at->gt(now()->subHour())) {
                        continue;
                    }
                    [$esc, $created] = $this->claim($a, 'ESCALATION', $now);
                    if (! $created) {
                        continue;
                    }
                    $esc->forceFill(['task_status' => 'OPEN'])->save();
                    $this->sendEscalationToPatient($a, $esc);
                    $this->staff->escalationOpened($esc);
                    $this->audit->log(null, 'system', 'APPOINTMENT_REMINDER_ESCALATED', "Appt #{$a->id} not confirmed", $a->clinic_id);
                    $escalated++;
                }
            });

        return ['escalated' => $escalated, 'closed' => $this->closeFinished()];
    }

    private function sendEscalationToPatient(Appointment $a, AppointmentReminder $esc): void
    {
        $patient = \App\Models\Patient::query()->find($a->patient_id, ['user_id']);
        if (! $patient) {
            return;
        }
        $doctor = $a->doctor()->value('full_name');
        $this->dispatcher->deliver([
            'user_id' => $patient->user_id, 'clinic_id' => $a->clinic_id, 'category' => 'reminder', 'type' => 'appointment_escalation', 'priority' => 'high',
            'title' => 'Please confirm your appointment',
            'lines' => ['We have not heard back about your upcoming appointment.', "Doctor: Dr. {$doctor}", 'Date: '.$a->appointment_date->toDateString(), 'Time: '.substr((string) $a->appointment_time, 0, 5), 'Booking ID: '.$a->booking_code, 'Please open your appointment in ClinicConnect and choose "Confirm attendance", or cancel it so the slot can be used by someone else.'],
            'related' => ['appointment', $a->id], 'subject' => ['reminder', $esc->id], 'cap' => true,
        ]);
    }

    /** Final status recorded: open tasks whose appointment is no longer waiting to happen are closed. @return int closed */
    public function closeFinished(): int
    {
        $n = 0;
        AppointmentReminder::query()->where('kind', 'ESCALATION')->whereIn('task_status', ['OPEN', 'CALLED'])->get()->each(function ($r) use (&$n) {
            $a = Appointment::query()->find($r->appointment_id, ['id', 'status']);
            if ($a && $a->status !== 'CONFIRMED') {
                $r->forceFill(['task_status' => 'RESOLVED', 'task_note' => 'Closed automatically: appointment is now '.str_replace('_', ' ', strtolower($a->status)), 'resolved_at' => now()])->save();
                $n++;
            }
        });

        return $n;
    }

    /** Reception: record that the patient was phoned (CALLED) or that the task is done (RESOLVED). */
    public function updateTask(AppointmentReminder $r, string $status, ?string $note, User $actor): AppointmentReminder
    {
        if ($r->kind !== 'ESCALATION' || ! in_array($status, ['CALLED', 'RESOLVED'], true)) {
            throw new BookingException('Choose a valid task status.');
        }
        if ($r->task_status === 'RESOLVED') {
            throw BookingException::conflict('This task is already resolved.');
        }
        $attrs = ['task_status' => $status, 'task_note' => $note ? mb_substr(trim($note), 0, 255) : $r->task_note];
        if ($status === 'RESOLVED') {
            $attrs += ['resolved_by_user_id' => $actor->id, 'resolved_at' => now()];
        }
        $r->forceFill($attrs)->save();
        $this->audit->log($actor->id, $actor->role, 'APPOINTMENT_REMINDER_TASK', "Reminder task #{$r->id} -> {$status}", $r->clinic_id);

        return $r->refresh();
    }

    /** Patient's preferred lead time in hours (null = clinic default). */
    public function leadHoursFor(int $userId): ?int
    {
        $v = NotificationUserSetting::query()->where('user_id', $userId)->value('reminder_lead_hours');

        return $v ? (int) $v : null;
    }
}
