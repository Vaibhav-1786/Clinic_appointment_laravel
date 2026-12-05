<?php

namespace App\Services\Appointments;

use App\Events\AppointmentSlotFreed;
use App\Events\AppointmentStatusChanged;
use App\Models\Appointment;
use App\Models\AppointmentRequest;
use App\Models\AppointmentStatusHistory;
use App\Models\AppointmentWaitlistEntry;
use App\Models\FamilyMember;
use App\Models\Patient;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Patients\PatientLocationScope;
use Illuminate\Support\Facades\DB;

/**
 * The only place that creates, moves or cancels appointments.
 *
 * DOUBLE-BOOKING PROTECTION (the part that matters)
 *  1. Every booking/reschedule/cancel/status change takes a row lock on the per-doctor/per-day guard
 *     row (doctor_day_locks) FIRST. Guard rows are created in autocommit before the transaction so the
 *     lock is a plain record lock on a row that already exists (no gap locks, no S->X upgrade deadlocks).
 *     When two dates are involved (reschedule) locks are taken in ascending date order (no lock-order deadlocks).
 *  2. Overlap is checked INSIDE that lock with locking reads (latest committed data, independent of the
 *     transaction snapshot) using   existing_start < new_end AND existing_end > new_start.
 *     The transaction runs at READ COMMITTED when we own it.
 *  3. Rescheduling UPDATES the same row after the check - there is never a moment with two reservations.
 *  4. The original UNIQUE(active_slot_key) trigger rule stays as a last-resort backstop for identical starts.
 *
 * Status rules are the original VALID_TRANSITIONS. Slots are freed when status becomes CANCELLED/NO_SHOW.
 */
class BookingService
{
    /** From the original appointments.py */
    public const TRANSITIONS = [
        'CONFIRMED' => ['CHECKED_IN', 'CANCELLED', 'NO_SHOW'],
        'CHECKED_IN' => ['IN_CONSULTATION', 'CANCELLED'],
        'IN_CONSULTATION' => ['COMPLETED'],
    ];

    public const OPEN_REQUEST_STATUSES = ['PENDING', 'UNDER_REVIEW', 'RESCHEDULED'];

    public function __construct(
        private readonly SlotService $slots,
        private readonly AppointmentCodeGenerator $codes,
        private readonly AppointmentNotifier $notifier,
        private readonly AuditLogger $audit,
        private readonly PatientLocationScope $location,
    ) {}

    // =====================================================================================
    // Patient: request an appointment (no slot is reserved until a receptionist approves)
    // =====================================================================================

    public function createRequest(Patient $patient, User $actor, array $data, bool $enforceHorizon = true): AppointmentRequest
    {
        $doctorId = (int) $data['doctor_id'];
        $clinicId = (int) $data['clinic_id'];
        $date = (string) $data['requested_date'];
        $time = $this->normalizeTime((string) $data['requested_time']);
        $mode = $data['consultation_mode'] ?? 'IN_PERSON';

        // A patient can only request clinics of their own saved city (staff booking by phone on a patient's behalf are not restricted here).
        if ($actor->role === User::ROLE_PATIENT) {
            $this->location->assertClinicAllowed($patient, $clinicId);
        }
        $enforceHorizon ? $this->assertWithinHorizon($date) : $this->assertValidDate($date);
        $this->assertFamilyMember($patient->id, $data['family_member_id'] ?? null);
        $this->assertSlotOffered($doctorId, $clinicId, $date, $time);

        // The duplicate check and the insert must be one atomic step per patient, otherwise two simultaneous
        // submits (double click, two tabs) can both pass the check. The patient row lock
        // serialises them; the lock is held until the OUTERMOST transaction ends.
        $request = DB::transaction(function () use ($patient, $doctorId, $clinicId, $date, $time, $data, $mode) {
            Patient::query()->whereKey($patient->id)->lockForUpdate()->first(['id']);
            if ($this->patientHasBookingAt($patient->id, $doctorId, $date, $time, true)) {
                throw new BookingException('You already have a request or appointment with this doctor at that time.', BookingException::CONFLICT);
            }
            $r = new AppointmentRequest([
                'patient_id' => $patient->id, 'family_member_id' => $data['family_member_id'] ?? null,
                'doctor_id' => $doctorId, 'clinic_id' => $clinicId,
                'requested_date' => $date, 'requested_time' => $time,
                'reason' => $data['reason'] ?? '', 'consultation_mode' => $mode,
            ]);
            $r->forceFill(['status' => 'PENDING'])->save();

            return $r;
        }, 3);
        $this->audit->log($actor->id, $actor->role, 'APPOINTMENT_REQUEST_CREATED', "Request #{$request->id}");

        return $request;
    }

    /** An open request or a slot-holding appointment of this patient with this doctor at exactly this time. */
    public function patientHasBookingAt(int $patientId, int $doctorId, string $date, string $time, bool $lock = false): bool
    {
        $requests = AppointmentRequest::query()->where('patient_id', $patientId)->where('doctor_id', $doctorId)
            ->whereDate('requested_date', $date)->where('requested_time', $time)->whereIn('status', self::OPEN_REQUEST_STATUSES);
        $appointments = Appointment::query()->where('patient_id', $patientId)->where('doctor_id', $doctorId)
            ->whereDate('appointment_date', $date)->where('appointment_time', $time)->holdingSlot();
        if ($lock) {     // locking reads see the latest committed rows whatever the transaction snapshot is
            $requests->lockForUpdate();
            $appointments->lockForUpdate();
        }

        return $requests->exists() || $appointments->exists();
    }

    /**
     * Receptionist books on behalf of a patient and confirms in ONE transaction: the request row, the
     * reservation (same locked, overlap-checked path as every other booking) and the approval either all
     * happen or none do. Used by the phone / in-person booking screen when the receptionist chooses "confirm now".
     */
    public function bookConfirmedForPatient(Patient $patient, User $actor, ?int $receptionistId, array $data, string $note): Appointment
    {
        $doctorId = (int) $data['doctor_id'];
        $clinicId = (int) $data['clinic_id'];
        $date = (string) $data['requested_date'];
        $time = $this->normalizeTime((string) $data['requested_time']);

        $this->assertWithinHorizon($date);
        $this->assertFamilyMember($patient->id, $data['family_member_id'] ?? null);
        if ($this->patientHasBookingAt($patient->id, $doctorId, $date, $time)) {
            throw new BookingException('This patient already has a request or appointment with this doctor at that time.', BookingException::CONFLICT);
        }

        $appointment = $this->locked($doctorId, [$date], function () use ($patient, $actor, $receptionistId, $data, $doctorId, $clinicId, $date, $time, $note) {
            $req = new AppointmentRequest([
                'patient_id' => $patient->id, 'family_member_id' => $data['family_member_id'] ?? null,
                'doctor_id' => $doctorId, 'clinic_id' => $clinicId, 'requested_date' => $date, 'requested_time' => $time,
                'reason' => $data['reason'] ?? '', 'consultation_mode' => $data['consultation_mode'] ?? 'IN_PERSON',
            ]);
            $req->forceFill(['status' => 'PENDING'])->save();

            $appt = $this->reserve([
                'patient_id' => $patient->id, 'family_member_id' => $data['family_member_id'] ?? null,
                'doctor_id' => $doctorId, 'clinic_id' => $clinicId, 'date' => $date, 'time' => $time,
                'reason' => $data['reason'] ?? '', 'mode' => $data['consultation_mode'] ?? 'IN_PERSON', 'request_id' => $req->id,
            ], null, $actor, $note);
            $req->forceFill(['status' => 'APPROVED', 'receptionist_id' => $receptionistId])->save();

            return $appt;
        });

        $this->audit->log($actor->id, $actor->role, 'APPOINTMENT_BOOKED_BY_STAFF', "Appt #{$appointment->id} - {$note}");
        $this->notifier->confirmed($appointment);

        return $appointment;
    }

    // =====================================================================================
    // Receptionist: approve / reject / reschedule / cancel a request
    // =====================================================================================

    public function approveRequest(AppointmentRequest $request, User $actor, ?int $receptionistId): Appointment
    {
        $appointment = $this->locked($request->doctor_id, [$request->requested_date->toDateString()], function () use ($request, $receptionistId, $actor) {
            $req = AppointmentRequest::query()->lockForUpdate()->findOrFail($request->id);
            if (! in_array($req->status, self::OPEN_REQUEST_STATUSES, true)) {
                throw BookingException::conflict("Cannot approve a request in status {$req->status}.");
            }
            if ($req->doctor_id !== $request->doctor_id || ! $req->requested_date->equalTo($request->requested_date)) {
                throw BookingException::conflict('This request was changed by someone else. Please reload and try again.');
            }

            $appt = $this->reserve([
                'patient_id' => $req->patient_id, 'family_member_id' => $req->family_member_id,
                'doctor_id' => $req->doctor_id, 'clinic_id' => $req->clinic_id,
                'date' => $req->requested_date->toDateString(), 'time' => $req->requested_time,
                'reason' => $req->reason, 'mode' => $req->consultation_mode, 'request_id' => $req->id,
            ], null, $actor, 'Approved from request #'.$req->id);
            $req->forceFill(['status' => 'APPROVED', 'receptionist_id' => $receptionistId])->save();

            return $appt;
        });

        $this->audit->log($actor->id, 'receptionist', 'APPOINTMENT_APPROVED', "Request #{$request->id} -> Appt #{$appointment->id}");
        $this->notifier->confirmed($appointment);

        return $appointment;
    }

    public function rejectRequest(AppointmentRequest $request, User $actor, ?int $receptionistId, ?string $reason): void
    {
        $affected = AppointmentRequest::query()->whereKey($request->id)->whereIn('status', ['PENDING', 'UNDER_REVIEW'])
            ->update(['status' => 'REJECTED', 'receptionist_id' => $receptionistId, 'decision_note' => $reason ?? '']);
        if ($affected !== 1) {
            throw BookingException::conflict('Only pending requests can be rejected.');
        }
        $this->audit->log($actor->id, 'receptionist', 'APPOINTMENT_REJECTED', "Request #{$request->id}");
        $this->notifier->requestRejected($request, $reason);
        $this->slotFreed($request->doctor_id, $request->clinic_id, $request->requested_date->toDateString(), $request->requested_time);
    }

    public function rescheduleRequest(AppointmentRequest $request, User $actor, ?int $receptionistId, string $newDate, string $newTime): void
    {
        $newTime = $this->normalizeTime($newTime);
        $this->assertWithinHorizon($newDate);
        $this->assertSlotOffered($request->doctor_id, $request->clinic_id, $newDate, $newTime);

        $affected = AppointmentRequest::query()->whereKey($request->id)->whereIn('status', self::OPEN_REQUEST_STATUSES)
            ->update(['requested_date' => $newDate, 'requested_time' => $newTime, 'status' => 'RESCHEDULED', 'receptionist_id' => $receptionistId]);
        if ($affected !== 1) {
            throw BookingException::conflict('Only open requests can be rescheduled.');
        }
        $this->audit->log($actor->id, 'receptionist', 'APPOINTMENT_RESCHEDULED', "Request #{$request->id}");
        $this->notifier->requestRescheduled($request->refresh());
    }

    public function cancelRequest(AppointmentRequest $request, User $actor, ?string $reason = null): void
    {
        $request->refresh();
        if ($request->status === 'APPROVED') {
            $appt = Appointment::query()->where('request_id', $request->id)->first();
            if (! $appt) {
                throw BookingException::conflict('This request has no appointment to cancel.');
            }
            $this->cancel($appt, $actor, $reason);

            return;
        }
        $affected = AppointmentRequest::query()->whereKey($request->id)->whereIn('status', self::OPEN_REQUEST_STATUSES)->update(['status' => 'CANCELLED']);
        if ($affected !== 1) {
            throw BookingException::conflict("A request in status {$request->status} cannot be cancelled.");
        }
        $this->audit->log($actor->id, $actor->role, 'APPOINTMENT_CANCELLED', "Request #{$request->id}");
        $this->slotFreed($request->doctor_id, $request->clinic_id, $request->requested_date->toDateString(), $request->requested_time);
    }

    // =====================================================================================
    // Appointments: cancel / reschedule / status
    // =====================================================================================

    public function cancel(Appointment $appointment, User $actor, ?string $reason = null): Appointment
    {
        $date = $appointment->appointment_date->toDateString();
        $freed = $this->locked($appointment->doctor_id, [$date], function () use ($appointment, $actor, $reason) {
            $a = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            // Patients may cancel only CONFIRMED appointments; staff follow the original transition table.
            $cancellable = $actor->role === User::ROLE_PATIENT
                ? ['CONFIRMED']
                : array_keys(array_filter(self::TRANSITIONS, fn (array $to) => in_array('CANCELLED', $to, true)));
            if (! in_array($a->status, $cancellable, true)) {
                throw new BookingException($a->status === 'CANCELLED'
                    ? 'This appointment is already cancelled.'
                    : "An appointment in status {$a->status} cannot be cancelled.", BookingException::CONFLICT);
            }
            $from = $a->status;
            $a->forceFill(['status' => 'CANCELLED', 'cancellation_reason' => $reason ? mb_substr($reason, 0, 255) : null])->save();
            if ($a->request_id) {
                AppointmentRequest::query()->whereKey($a->request_id)->where('status', 'APPROVED')->update(['status' => 'CANCELLED']);
            }
            $this->history($a, 'CANCELLED', $actor, $from, 'CANCELLED', $reason);
            event(new AppointmentStatusChanged($a->id, $from, 'CANCELLED', $actor));

            return $a->refresh();   // reload: the DB trigger rewrites active_slot_key
        });

        $this->audit->log($actor->id, $actor->role, 'APPOINTMENT_CANCELLED', "Appt #{$freed->id}");
        $this->notifier->cancelled($freed, $actor->role);
        $this->slotFreed($freed->doctor_id, $freed->clinic_id, $date, $freed->appointment_time);

        return $freed;
    }

    public function reschedule(Appointment $appointment, string $newDate, string $newTime, User $actor, ?string $note = null): Appointment
    {
        $newTime = $this->normalizeTime($newTime);
        $this->assertWithinHorizon($newDate);
        $oldDate = $appointment->appointment_date->toDateString();
        $oldTime = $appointment->appointment_time;

        $moved = $this->locked($appointment->doctor_id, [$oldDate, $newDate], function () use ($appointment, $newDate, $newTime, $actor, $note) {
            $a = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            if ($a->status !== 'CONFIRMED') {
                throw BookingException::conflict('Only confirmed appointments can be rescheduled.');
            }
            if ($a->appointment_date->toDateString() === $newDate && $this->normalizeTime($a->appointment_time) === $newTime) {
                throw new BookingException('Please choose a different date or time than the current one.');
            }
            $oldD = $a->appointment_date->toDateString();
            $oldT = $a->appointment_time;

            // The appointment's own interval is excluded: moving 10:00 -> 10:15 must not clash with itself.
            $slot = $this->checkedSlot($a->doctor_id, $a->clinic_id, $newDate, $newTime, $a->id);

            $a->forceFill([
                'appointment_date' => $newDate, 'appointment_time' => $slot['start'], 'end_time' => $slot['end'],
                'reminder_sent_at' => null,
            ])->save();
            $this->history($a, 'RESCHEDULED', $actor, 'CONFIRMED', 'CONFIRMED', $note, $oldD, $oldT, $newDate, $slot['start']);

            return $a->refresh();
        });

        $this->audit->log($actor->id, $actor->role, 'APPOINTMENT_RESCHEDULED', "Appt #{$moved->id}");
        $this->notifier->rescheduled($moved, $oldDate, $oldTime, $actor->role);
        $this->slotFreed($moved->doctor_id, $moved->clinic_id, $oldDate, $oldTime);

        return $moved;
    }

    public function changeStatus(Appointment $appointment, string $newStatus, User $actor): Appointment
    {
        if ($newStatus === 'CANCELLED') {
            return $this->cancel($appointment, $actor);            // one code path: reason, request sync, notifications
        }
        $date = $appointment->appointment_date->toDateString();
        $updated = $this->locked($appointment->doctor_id, [$date], function () use ($appointment, $newStatus, $actor) {
            $a = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            if (! in_array($newStatus, self::TRANSITIONS[$a->status] ?? [], true)) {
                throw new BookingException("Invalid transition {$a->status} -> {$newStatus}", BookingException::INVALID);
            }
            $from = $a->status;
            $a->forceFill(['status' => $newStatus])->save();
            $this->history($a, 'STATUS_CHANGE', $actor, $from, $newStatus);
            event(new AppointmentStatusChanged($a->id, $from, $newStatus, $actor));   // OPD queue stays in step (same transaction)

            return $a->refresh();
        });

        $this->audit->log($actor->id, $actor->role, 'APPOINTMENT_STATUS_CHANGE', "#{$updated->id} -> {$newStatus}");
        if ($newStatus === 'NO_SHOW') {
            $this->slotFreed($updated->doctor_id, $updated->clinic_id, $date, $updated->appointment_time);
        }

        return $updated;
    }

    /**
     * Milestone 8: a patient who CHECKED IN but never answers the call becomes NO_SHOW. The original VALID_TRANSITIONS table has no
     * CHECKED_IN -> NO_SHOW edge and that public table is unchanged; this dedicated path exists only for the OPD queue's "missed" action.
     */
    public function markNoShowAfterCheckIn(Appointment $appointment, User $actor, ?string $reason = null): Appointment
    {
        $date = $appointment->appointment_date->toDateString();
        $updated = $this->locked($appointment->doctor_id, [$date], function () use ($appointment, $actor, $reason) {
            $a = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            if ($a->status !== 'CHECKED_IN') {
                throw BookingException::conflict("An appointment in status {$a->status} cannot be marked as missed from the queue.");
            }
            $a->forceFill(['status' => 'NO_SHOW'])->save();
            $this->history($a, 'STATUS_CHANGE', $actor, 'CHECKED_IN', 'NO_SHOW', $reason ? mb_substr($reason, 0, 255) : 'Checked in, but did not respond when called');
            event(new AppointmentStatusChanged($a->id, 'CHECKED_IN', 'NO_SHOW', $actor));

            return $a->refresh();
        });
        $this->audit->log($actor->id, $actor->role, 'APPOINTMENT_STATUS_CHANGE', "#{$updated->id} -> NO_SHOW (missed after check-in)");
        $this->slotFreed($updated->doctor_id, $updated->clinic_id, $date, $updated->appointment_time);

        return $updated;
    }

    // =====================================================================================
    // Waitlist claim (creates an appointment directly, as in the original)
    // =====================================================================================

    /** @return Appointment|null null when the slot was taken (the entry goes back to WAITING) */
    public function bookFromWaitlist(AppointmentWaitlistEntry $entry, User $actor): ?Appointment
    {
        $date = $entry->preferred_date->toDateString();
        $appt = $this->locked($entry->doctor_id, [$date], function () use ($entry, $actor, $date) {
            $e = AppointmentWaitlistEntry::query()->lockForUpdate()->findOrFail($entry->id);
            if ($e->status !== 'NOTIFIED') {
                throw BookingException::conflict('This waitlist entry has no available slot to claim right now.');
            }
            $from = substr((string) $e->preferred_time_start, 0, 5);
            $to = substr((string) $e->preferred_time_end, 0, 5);
            $chosen = null;
            foreach ($this->slots->slots($e->doctor_id, $e->clinic_id, $date, null, true) as $s) {
                if ($s['available'] && $s['label'] >= $from && $s['label'] <= $to) {
                    $chosen = $s;
                    break;
                }
            }
            if (! $chosen) {
                $e->forceFill(['status' => 'WAITING'])->save();

                return null;
            }
            $appt = $this->reserve([
                'patient_id' => $e->patient_id, 'family_member_id' => $e->family_member_id,
                'doctor_id' => $e->doctor_id, 'clinic_id' => $e->clinic_id,
                'date' => $date, 'time' => $chosen['start'],
                'reason' => $e->reason ?: 'Claimed from waitlist', 'mode' => 'IN_PERSON', 'request_id' => null,
            ], null, $actor, 'Claimed from waitlist #'.$e->id);
            $e->forceFill(['status' => 'BOOKED'])->save();

            return $appt;
        });

        if ($appt) {
            $this->audit->log($actor->id, 'patient', 'WAITLIST_CLAIMED', "Waitlist #{$entry->id} -> Appt #{$appt->id}");
            $this->notifier->confirmed($appt);
        }

        return $appt;
    }

    /** Called by the reminder job after it has atomically claimed the reminder (reminder_sent_at set). */
    public function recordReminderSent(Appointment $a): void
    {
        $this->history($a, 'REMINDER_SENT', null, $a->status, $a->status, 'Automatic reminder');
        $this->notifier->reminder($a);
    }

    // =====================================================================================
    // Internals
    // =====================================================================================

    /**
     * Run $fn inside a transaction that holds the guard-row lock(s) for the doctor and date(s).
     * Idempotent closures only: a deadlock victim is retried up to 3 times.
     */
    public function locked(int $doctorId, array $dates, callable $fn): mixed
    {
        $dates = array_values(array_unique($dates));
        sort($dates);
        foreach ($dates as $d) {                                  // autocommit: the guard row exists before we lock it
            DB::insert('INSERT IGNORE INTO doctor_day_locks (doctor_id, lock_date) VALUES (?, ?)', [$doctorId, $d]);
        }
        if (DB::transactionLevel() === 0) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }

        return DB::transaction(function () use ($doctorId, $dates, $fn) {
            foreach ($dates as $d) {
                DB::select('SELECT doctor_id FROM doctor_day_locks WHERE doctor_id = ? AND lock_date = ? FOR UPDATE', [$doctorId, $d]);
            }

            return $fn();
        }, 3);
    }

    /** Validate the slot under the lock (locking reads) and return it. Throws a user-friendly BookingException. */
    private function checkedSlot(int $doctorId, int $clinicId, string $date, string $time, ?int $ignoreId = null): array
    {
        $slot = $this->slots->find($doctorId, $clinicId, $date, $time, $ignoreId, true);
        if ($slot === null) {
            throw new BookingException($this->explainNoSlot($doctorId, $clinicId, $date), BookingException::INVALID);
        }
        if (! $slot['available']) {
            throw $slot['reason'] === 'past'
                ? new BookingException('That time has already passed. Please choose a later time.', BookingException::INVALID)
                : BookingException::conflict();
        }

        return $slot;
    }

    /** Create the appointment. MUST be called inside locked(). */
    private function reserve(array $spec, ?int $ignoreId, User $actor, ?string $note = null): Appointment
    {
        $this->assertFamilyMember((int) $spec['patient_id'], $spec['family_member_id'] ?? null);
        $slot = $this->checkedSlot((int) $spec['doctor_id'], (int) $spec['clinic_id'], $spec['date'], $this->normalizeTime($spec['time']), $ignoreId);

        $appt = new Appointment([
            'request_id' => $spec['request_id'] ?? null, 'patient_id' => $spec['patient_id'],
            'family_member_id' => $spec['family_member_id'] ?? null, 'doctor_id' => $spec['doctor_id'],
            'clinic_id' => $spec['clinic_id'], 'appointment_date' => $spec['date'],
            'appointment_time' => $slot['start'], 'end_time' => $slot['end'],
            'reason' => $spec['reason'] ?? '', 'consultation_mode' => $spec['mode'] ?? 'IN_PERSON',
        ]);
        $appt->forceFill(['status' => 'CONFIRMED', 'booking_code' => $this->codes->generate()])->save();
        $this->history($appt, 'BOOKED', $actor, null, 'CONFIRMED', $note);

        return $appt->refresh();
    }

    private function history(Appointment $a, string $event, ?User $actor, ?string $from, ?string $to, ?string $note = null, ?string $oldDate = null, ?string $oldTime = null, ?string $newDate = null, ?string $newTime = null): void
    {
        (new AppointmentStatusHistory)->forceFill([
            'appointment_id' => $a->id, 'event' => $event, 'from_status' => $from, 'to_status' => $to,
            'changed_by_user_id' => $actor?->id, 'actor_role' => $actor?->role,
            'note' => $note !== null ? mb_substr($note, 0, 255) : null,
            'old_date' => $oldDate, 'old_time' => $oldTime, 'new_date' => $newDate, 'new_time' => $newTime,
        ])->save();
    }

    private function assertSlotOffered(int $doctorId, int $clinicId, string $date, string $time): void
    {
        $slot = $this->slots->find($doctorId, $clinicId, $date, $time);
        if ($slot === null) {
            throw new BookingException($this->explainNoSlot($doctorId, $clinicId, $date), BookingException::INVALID);
        }
        if (! $slot['available']) {
            throw $slot['reason'] === 'past'
                ? new BookingException('That time has already passed. Please choose a later time.', BookingException::INVALID)
                : BookingException::conflict();
        }
    }

    /** Turn "no such slot" into the most helpful reason (original messages where they existed). */
    public function explainNoSlot(int $doctorId, int $clinicId, string $date): string
    {
        $day = $this->slots->parseDate($date);
        if (! $day) {
            return 'Please enter a valid date (YYYY-MM-DD).';
        }
        if ($day->lt(ClinicTime::today())) {
            return 'Cannot request an appointment in the past';
        }
        if (! $this->slots->doctorServesClinic($doctorId, $clinicId)) {
            return 'Doctor is not associated with this clinic';
        }
        if (\App\Models\ClinicHoliday::query()->where('clinic_id', $clinicId)->whereDate('holiday_date', $date)->exists()) {
            return 'The clinic is closed on that date.';
        }
        if (\App\Models\DoctorLeave::query()->where('doctor_id', $doctorId)->whereDate('leave_date', $date)->exists()) {
            return 'The doctor is on leave on that date.';
        }
        if ($this->slots->slots($doctorId, $clinicId, $date) === []) {
            return 'The doctor does not see patients at this clinic on that day.';
        }

        return 'That time is not one of the doctor\'s available slots. Please pick a listed time.';
    }

    /** Date must exist and not be in the past. */
    private function assertValidDate(string $date): void
    {
        if (! $this->slots->parseDate($date)) {
            throw new BookingException('Please enter a valid date (YYYY-MM-DD).');
        }
    }

    private function assertWithinHorizon(string $date): void
    {
        $d = $this->slots->parseDate($date);
        if (! $d) {
            throw new BookingException('Please enter a valid date (YYYY-MM-DD).');
        }
        if ($d->gt(ClinicTime::today()->addDays((int) config('clinicconnect.appointments.horizon_days', 365)))) {
            throw new BookingException('That date is too far in the future.');
        }
    }

    private function assertFamilyMember(int $patientId, mixed $familyMemberId): void
    {
        if ($familyMemberId && ! FamilyMember::query()->whereKey($familyMemberId)->where('patient_id', $patientId)->where('is_active', 1)->exists()) {
            throw new BookingException('Family member not found');
        }
    }

    public function normalizeTime(string $time): string
    {
        $m = ClinicTime::minutes($time);
        if ($m === null) {
            throw new BookingException('Please enter a valid time (HH:MM).');
        }

        return ClinicTime::fromMinutes($m);
    }

    private function slotFreed(int $doctorId, int $clinicId, string $date, string $time): void
    {
        event(new AppointmentSlotFreed($doctorId, $clinicId, $date, $time));
    }
}
