<?php

namespace App\Services\Appointments;

use App\Mail\AppointmentMail;
use App\Models\Appointment;
use App\Models\AppointmentRequest;
use App\Models\AppointmentWaitlistEntry;
use App\Models\Patient;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Notifications\StaffNotifier;
use App\Services\Reminders\ReminderService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * In-app notification (notifications table, honouring notification_preferences like the original
 * add_notification()) + a queued e-mail to the account holder. Since Milestone 8 every message goes through
 * NotificationDispatcher (preferences, quiet hours, delivery tracking, retries) and confirmations/reminders are also recorded as
 * appointment_reminders rows. Failures are logged and swallowed: a mail outage must never undo or block a booking.
 */
class AppointmentNotifier
{
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
        private readonly ReminderService $reminders,
        private readonly StaffNotifier $staff,
    ) {}

    /** Same keyword -> category mapping as the original helpers.py */
    private const CATEGORY_KEYWORDS = [
        'appointment' => ['appoint'], 'payment' => ['pay', 'invoice', 'bill', 'refund'],
        'prescription' => ['prescri', 'medicine', 'medication'],
        'follow_up' => ['follow'], 'emergency' => ['sos', 'emergency'],
    ];

    public function confirmed(Appointment $a): void
    {
        $subject = $this->subject($a, 'CONFIRMATION');
        $this->send($a->patient_id, 'appointment_approved', 'Appointment Approved', $this->detailLines($a, 'Your appointment has been approved.'), $a, $subject);
    }

    public function rescheduled(Appointment $a, string $oldDate, string $oldTime, ?string $byRole = null): void
    {
        $lines = $this->detailLines($a, 'Your appointment has been rescheduled.');
        array_splice($lines, 1, 0, ['Previously: '.$oldDate.' '.substr($oldTime, 0, 5)]);
        $this->send($a->patient_id, 'appointment_rescheduled', 'Appointment Rescheduled', $lines, $a);
        if ($byRole === 'patient') {
            $this->staff->appointmentChanged($a, 'rescheduled the appointment (was '.$oldDate.' '.substr($oldTime, 0, 5).')');
        }
    }

    public function cancelled(Appointment $a, string $byRole): void
    {
        $lines = $this->detailLines($a, $byRole === 'patient' ? 'You cancelled this appointment.' : 'Your appointment was cancelled by the clinic.');
        if ($a->cancellation_reason) {
            $lines[] = 'Reason: '.$a->cancellation_reason;
        }
        $this->send($a->patient_id, 'appointment_cancelled', 'Appointment Cancelled', $lines, $a);
        if ($byRole === 'patient') {
            $this->staff->appointmentChanged($a, 'cancelled the appointment');
        }
    }

    public function reminder(Appointment $a): void
    {
        $lines = $this->detailLines($a, 'This is a reminder of your upcoming appointment.');
        $lines[] = 'Please open the appointment in ClinicConnect and choose "Confirm attendance" (or cancel it if you cannot come).';
        $this->send($a->patient_id, 'appointment_reminder', 'Appointment Reminder', $lines, $a, $this->subject($a, 'UPCOMING'));
    }

    public function requestRejected(AppointmentRequest $r, ?string $reason): void
    {
        $this->send($r->patient_id, 'appointment_rejected', 'Appointment Rejected', ['Your appointment request has been rejected.', 'Reason: '.($reason ?: 'Not specified')]);
    }

    public function requestRescheduled(AppointmentRequest $r): void
    {
        $doctor = $r->doctor()->value('full_name');
        $this->send($r->patient_id, 'appointment_rescheduled', 'Appointment Rescheduled', [
            'Your appointment request has been rescheduled by the clinic.',
            'New Date: '.$r->requested_date->toDateString(), 'New Time: '.substr((string) $r->requested_time, 0, 5), 'Doctor: Dr. '.$doctor,
            'It will be confirmed once the clinic approves it.',
        ]);
    }

    public function waitlistAvailable(AppointmentWaitlistEntry $e): void
    {
        $doctor = $e->doctor()->value('full_name');
        $this->send($e->patient_id, 'waitlist_availability', 'A Slot Opened Up!', [
            "A slot with Dr. {$doctor} on ".$e->preferred_date->toDateString().' is now available. Open your Waitlist page to claim it before someone else does.',
        ]);
    }

    // ----------------------------------------------------------------------------------

    /** @return list<string> */
    private function detailLines(Appointment $a, string $intro): array
    {
        $doctor = $a->doctor()->value('full_name');
        $clinic = $a->clinic()->value('name');

        return [
            $intro, "Doctor: Dr. {$doctor}", "Clinic: {$clinic}",
            'Date: '.$a->appointment_date->toDateString(), 'Time: '.substr((string) $a->appointment_time, 0, 5),
            'Booking ID: '.$a->booking_code,
        ];
    }

    /** @return array{0:string,1:int}|null the (reminder row) subject used to deduplicate delivery, or null when tracking itself failed */
    private function subject(Appointment $a, string $kind): ?array
    {
        try {
            [$r] = $this->reminders->claim($a, $kind);

            return ['reminder', $r->id];
        } catch (Throwable $e) {
            Log::error('Reminder bookkeeping failed', ['kind' => $kind, 'exception' => $e::class]);

            return null;
        }
    }

    private function send(int $patientId, string $type, string $title, array $lines, ?Appointment $about = null, ?array $subject = null): void
    {
        try {
            $patient = Patient::query()->with('user:id,email,is_active')->find($patientId);
            if (! $patient?->user) {
                return;
            }
            $this->dispatcher->deliver([
                'user_id' => $patient->user_id, 'clinic_id' => $about?->clinic_id, 'category' => $this->category($type), 'type' => $type,
                'title' => $title, 'lines' => $lines, 'priority' => 'normal',
                'related' => $about ? ['appointment', $about->id] : null, 'subject' => $subject,
                'cap' => $type === 'appointment_reminder',
            ]);
        } catch (Throwable $e) {
            Log::error('Appointment notification failed', ['type' => $type, 'patient_id' => $patientId, 'exception' => $e::class]);
        }
    }

    private function category(string $type): string
    {
        $t = strtolower($type);
        foreach (self::CATEGORY_KEYWORDS as $category => $words) {
            foreach ($words as $w) {
                if (str_contains($t, $w)) {
                    return $category;
                }
            }
        }

        return 'system';
    }
}
