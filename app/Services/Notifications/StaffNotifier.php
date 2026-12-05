<?php

namespace App\Services\Notifications;

use App\Models\Appointment;
use App\Models\AppointmentReminder;
use App\Models\Doctor;
use App\Models\NotificationDelivery;
use App\Models\OpdQueueEntry;
use App\Models\Receptionist;
use App\Models\User;
use App\Services\Appointments\ReceptionistScope;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Operational in-app alerts for staff (receptionists, doctors, admins) and queue/billing notices for patients.
 * IN-APP ONLY: e-mail is not used for staff alerts. Content stays minimal (token numbers, names the recipient may already see on
 * their own screens) and never carries clinical detail. Failures are logged and swallowed: an alert must never break the action it describes.
 */
class StaffNotifier
{
    public function __construct(private readonly NotificationDispatcher $dispatcher, private readonly ReceptionistScope $scope) {}

    // ---- Queue ------------------------------------------------------------------------------------

    public function tokenIssued(OpdQueueEntry $e, bool $walkIn): void
    {
        $this->safe(function () use ($e, $walkIn) {
            $doctor = Doctor::query()->find($e->doctor_id);
            $title = $walkIn ? 'Walk-in added to the queue' : 'Patient checked in';
            $lines = ['Token '.$e->tokenLabel().' - '.$e->displayName(), 'Doctor: Dr. '.($doctor?->full_name ?? '?')];
            if ($e->late_minutes) {
                $lines[] = 'Arrived about '.$e->late_minutes.' min after the appointment time.';
            }
            if ($doctor) {
                $this->to($doctor->user_id, $e->clinic_id, 'queue', 'opd_arrival', 'Patient arrived: '.$e->displayName(), $lines, 'high', ['opd_queue', $e->id]);
            }
            foreach (array_diff($this->receptionists($e->clinic_id, $e->doctor_id), [(int) $doctor?->user_id]) as $uid) {   // the doctor was already told above
                $this->to($uid, $e->clinic_id, 'queue', $walkIn ? 'opd_walkin' : 'opd_checkin', $title, $lines, 'normal', ['opd_queue', $e->id]);
            }
        });
    }

    /** Patient-facing: your token was called. In-app only, no e-mail (it is only useful in the next few minutes). */
    public function tokenCalled(OpdQueueEntry $e): void
    {
        $this->safe(function () use ($e) {
            $patient = $e->patient_id ? \App\Models\Patient::query()->find($e->patient_id, ['id', 'user_id']) : null;
            if ($patient?->user_id) {
                $doctor = Doctor::query()->find($e->doctor_id, ['full_name']);
                $this->to($patient->user_id, $e->clinic_id, 'queue', 'opd_called', 'Your token '.$e->tokenLabel().' is being called', ['Please go to Dr. '.($doctor?->full_name ?? 'the doctor').'.'], 'urgent', ['opd_queue', $e->id]);
            }
        });
    }

    public function longWait(OpdQueueEntry $e, int $minutes): void
    {
        $this->safe(function () use ($e, $minutes) {
            $doctor = Doctor::query()->find($e->doctor_id, ['full_name']);
            $lines = ['Token '.$e->tokenLabel().' has been waiting about '.$minutes.' minutes.', 'Doctor: Dr. '.($doctor?->full_name ?? '?')];
            // One alert per token and recipient: the (subject_type, subject_id, channel) UNIQUE key deduplicates repeated scheduler runs.
            foreach (array_unique([...$this->receptionists($e->clinic_id, $e->doctor_id), ...$this->admins()]) as $uid) {
                $this->to($uid, $e->clinic_id, 'queue', 'opd_long_wait', 'Long wait in the queue', $lines, 'high', ['opd_queue', $e->id], ['opd_wait_'.$uid, $e->id]);
            }
        });
    }

    // ---- Appointments ------------------------------------------------------------------------------

    /** A patient cancelled / rescheduled: tell the doctor and the receptionists who manage that doctor. */
    public function appointmentChanged(Appointment $a, string $what): void
    {
        $this->safe(function () use ($a, $what) {
            $patient = \App\Models\Patient::query()->find($a->patient_id, ['full_name']);
            $lines = [($patient?->full_name ?? 'A patient').' '.$what, 'Date: '.$a->appointment_date->toDateString().' '.substr((string) $a->appointment_time, 0, 5), 'Booking ID: '.$a->booking_code];
            $doctor = Doctor::query()->find($a->doctor_id, ['user_id']);
            if ($doctor) {
                $this->to($doctor->user_id, $a->clinic_id, 'appointment', 'appointment_changed', 'Appointment changed', $lines, 'normal', ['appointment', $a->id]);
            }
            foreach (array_diff($this->receptionists($a->clinic_id, $a->doctor_id), [(int) $doctor?->user_id]) as $uid) {   // the doctor was already told above
                $this->to($uid, $a->clinic_id, 'appointment', 'appointment_changed', 'Appointment changed', $lines, 'normal', ['appointment', $a->id]);
            }
        });
    }

    // ---- Reminders and deliveries ------------------------------------------------------------------

    public function escalationOpened(AppointmentReminder $r): void
    {
        $this->safe(function () use ($r) {
            $a = Appointment::query()->with('patient:id,full_name')->find($r->appointment_id);
            if (! $a) {
                return;
            }
            $lines = [($a->patient?->full_name ?? 'A patient').' has not confirmed the appointment.', 'Date: '.$a->appointment_date->toDateString().' '.substr((string) $a->appointment_time, 0, 5), 'Please contact the patient. This is a planning aid; nothing is cancelled automatically.'];
            foreach ($this->receptionists($a->clinic_id, $a->doctor_id) as $uid) {
                $this->to($uid, $a->clinic_id, 'reminder', 'reminder_escalation', 'Unconfirmed appointment needs a call', $lines, 'high', ['reminder', $r->id]);
            }
        });
    }

    /** A message finally failed after all retries. */
    public function deliveryFailed(NotificationDelivery $d): void
    {
        $this->safe(function () use ($d) {
            $lines = ['A "'.$d->title.'" message could not be sent by e-mail after '.$d->attempts.' attempts.', 'Reason: '.($d->last_error ?: 'unknown'), 'Check the recipient\'s e-mail address, or contact them another way.'];
            if ($d->clinic_id) {
                foreach ($this->receptionists((int) $d->clinic_id, null) as $uid) {
                    $this->to($uid, (int) $d->clinic_id, 'system', 'delivery_failed', 'E-mail delivery failed', $lines, 'high', $d->subject_type === 'reminder' ? ['reminder', (int) $d->subject_id] : null);
                }
            }
            foreach ($this->admins() as $uid) {
                $this->to($uid, $d->clinic_id ? (int) $d->clinic_id : null, 'system', 'delivery_failed', 'E-mail delivery failed', $lines, 'high', null);
            }
        });
    }

    // ---- Billing (patient, in-app only, no amounts) ----------------------------------------------------

    public function invoiceIssued(int $patientId, int $clinicId, string $invoiceNumber, int $invoiceId): void
    {
        $this->billing($patientId, $clinicId, 'invoice_issued', 'Invoice issued', ['Invoice '.$invoiceNumber.' is ready. Open Billing to view it.'], $invoiceId);
    }

    public function paymentRecorded(int $patientId, int $clinicId, string $invoiceNumber, int $invoiceId): void
    {
        $this->billing($patientId, $clinicId, 'payment_recorded', 'Payment received', ['A payment was recorded for invoice '.$invoiceNumber.'. Open Billing to view your receipt.'], $invoiceId);
    }

    private function billing(int $patientId, int $clinicId, string $type, string $title, array $lines, int $invoiceId): void
    {
        $this->safe(function () use ($patientId, $clinicId, $type, $title, $lines, $invoiceId) {
            $p = \App\Models\Patient::query()->find($patientId, ['user_id']);
            if ($p) {
                $this->to($p->user_id, $clinicId, 'payment', $type, $title, $lines, 'normal', ['invoice', $invoiceId]);
            }
        });
    }

    // ---- recipients -----------------------------------------------------------------------------------

    /**
     * @return list<int> user ids of active receptionists of the clinic who are allowed to manage $doctorId (all clinic receptionists when null).
     *                   In a doctor-managed clinic there are no receptionist recipients: the front-desk alerts go to the doctor(s) who run the desk instead
     *                   (that doctor, or every active doctor of the clinic when no doctor is given).
     */
    public function receptionists(int $clinicId, ?int $doctorId): array
    {
        if (app(\App\Services\Clinics\ClinicWorkflow::class)->isDoctorManaged($clinicId)) {
            return Doctor::query()
                ->whereIn('id', \App\Models\ClinicDoctor::query()->where('clinic_id', $clinicId)->where('status', 'active')->select('doctor_id'))
                ->when($doctorId !== null, fn ($q) => $q->whereKey($doctorId))
                ->whereIn('user_id', User::query()->where('is_active', 1)->select('id'))
                ->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        }
        $out = [];
        Receptionist::query()->where('clinic_id', $clinicId)->whereIn('user_id', User::query()->where('is_active', 1)->select('id'))->get()->each(function ($r) use (&$out, $clinicId, $doctorId) {
            if ($doctorId === null || $this->scope->canManageDoctor($r, $clinicId, $doctorId)) {
                $out[] = (int) $r->user_id;
            }
        });

        return $out;
    }

    /** @return list<int> */
    public function admins(): array
    {
        return User::query()->where('role', User::ROLE_ADMIN)->where('is_active', 1)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    private function to(int $userId, ?int $clinicId, string $category, string $type, string $title, array $lines, string $priority, ?array $related, ?array $subject = null): void
    {
        $this->dispatcher->deliver([
            'user_id' => $userId, 'clinic_id' => $clinicId, 'category' => $category, 'type' => $type, 'title' => $title, 'lines' => $lines,
            'priority' => $priority, 'related' => $related, 'channels' => ['in_app'], 'subject' => $subject,
        ]);
    }

    private function safe(callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            Log::error('Staff notification failed', ['exception' => $e::class]);
        }
    }
}
