<?php

namespace App\Services\Queue;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\OpdQueueEntry;
use App\Models\OpdQueueHistory;
use App\Models\Patient;
use App\Models\Receptionist;
use App\Models\User;
use App\Services\Appointments\BookingException;
use App\Services\Appointments\BookingService;
use App\Services\Appointments\ClinicTime;
use App\Services\Appointments\ReceptionistScope;
use App\Services\Appointments\SlotService;
use App\Services\AuditLogger;
use App\Services\Notifications\StaffNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * OPD queue on top of the legacy `opd_queue` table. It adds no booking logic: every appointment change goes through BookingService
 * (locked, overlap-checked, audited) and every queue mutation runs under the SAME per-doctor/day guard lock, so check-in, call, start and
 * complete for one doctor and day are fully serialised. Queue state and appointment state change in ONE transaction.
 *
 * Status vocabulary = the legacy enum (Waiting, Called, In Consultation, Completed, Cancelled, No Show, Skipped); no new status system.
 *
 *   Waiting         -> Called | Skipped | No Show | Cancelled
 *   Called          -> In Consultation | Waiting (recall) | Skipped | No Show | Cancelled
 *   In Consultation -> Completed
 *   Skipped         -> Waiting (late arrival re-queued, keeps its token) | No Show | Cancelled
 *   Completed / Cancelled / No Show are final.
 *
 * Who may do what (ROLE_TRANSITIONS): the doctor calls, starts and completes; the receptionist marks missed/skipped, re-queues and cancels.
 */
class OpdQueueService
{
    public const TRANSITIONS = [
        'Waiting' => ['Called', 'Skipped', 'No Show', 'Cancelled'],
        'Called' => ['In Consultation', 'Waiting', 'Skipped', 'No Show', 'Cancelled'],
        'In Consultation' => ['Completed'],
        'Skipped' => ['Waiting', 'No Show', 'Cancelled'],
    ];

    public const ROLE_TRANSITIONS = [
        'doctor' => [
            'Waiting' => ['Called', 'Skipped'],
            'Called' => ['In Consultation', 'Waiting', 'Skipped', 'No Show'],
            'In Consultation' => ['Completed'],
            'Skipped' => ['Waiting', 'No Show'],
        ],
        'receptionist' => [
            'Waiting' => ['Skipped', 'No Show', 'Cancelled'],
            'Called' => ['Waiting', 'Skipped', 'No Show', 'Cancelled'],
            'Skipped' => ['Waiting', 'No Show', 'Cancelled'],
        ],
    ];

    /** Statuses that keep the one-active-entry key (a skipped patient must be re-queued, never given a second token). */
    private const KEY_STATUSES = ['Waiting', 'Called', 'In Consultation', 'Skipped'];

    /** appointment_id => context for the entry the status listener is about to create (visit type, priority, reason). */
    private array $meta = [];

    public function __construct(
        private readonly BookingService $booking,
        private readonly SlotService $slots,
        private readonly OpdTokenService $tokens,
        private readonly ReceptionistScope $scope,
        private readonly AuditLogger $audit,
        private readonly StaffNotifier $staff,
    ) {}

    // =====================================================================================
    // Check-in of a scheduled appointment
    // =====================================================================================

    /**
     * Check a CONFIRMED appointment in for today and issue its token. Also repairs an appointment that is CHECKED_IN but has no token
     * (e.g. a failed earlier attempt or a check-in made before tokens existed). A second call never creates a second token.
     */
    public function checkIn(Appointment $appointment, User $actor, string $priority = 'normal', ?string $reason = null): OpdQueueEntry
    {
        $this->assertPriority($priority);
        $date = $appointment->appointment_date->toDateString();
        if ($date !== ClinicTime::today()->toDateString()) {
            throw new BookingException('Only today\'s appointments can be checked in.');
        }

        $entry = $this->booking->locked($appointment->doctor_id, [$date], function () use ($appointment, $actor, $priority, $reason) {
            $a = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $existing = OpdQueueEntry::query()->where('appointment_id', $a->id)->whereIn('status', self::KEY_STATUSES)->lockForUpdate()->first();
            if ($existing) {
                throw BookingException::conflict('This patient is already in the queue with token '.$existing->tokenLabel().'.');
            }
            $this->meta[$a->id] = ['visit_type' => 'APPOINTMENT', 'priority' => $priority, 'reason' => $reason];
            if ($a->status === 'CONFIRMED') {
                $this->booking->changeStatus($a, 'CHECKED_IN', $actor);          // the status listener creates the entry (same transaction)
            } elseif ($a->status === 'CHECKED_IN') {
                $this->onAppointmentStatus($a->id, 'CHECKED_IN', 'CHECKED_IN', $actor);   // repair: token missing
            } else {
                throw BookingException::conflict("An appointment in status {$a->status} cannot be checked in.");
            }
            unset($this->meta[$a->id]);

            return OpdQueueEntry::query()->where('appointment_id', $a->id)->whereIn('status', self::KEY_STATUSES)->firstOrFail();
        });

        $this->audit->log($actor->id, $actor->role, 'OPD_TOKEN_ISSUED', "Token {$entry->tokenLabel()} (check-in) appt #{$appointment->id}", $entry->clinic_id);

        return $entry;
    }

    // =====================================================================================
    // Walk-ins
    // =====================================================================================

    /**
     * Register a walk-in visit.
     *
     * Registered patient + a free slot today  -> a REAL appointment is booked through BookingService (same locks, same overlap checks),
     *                                           checked in, and a token issued - all in one transaction.
     * No free slot                            -> WalkInNoSlotException unless $d['allow_unbooked'] is true, in which case the patient waits as
     *                                           an explicitly UNBOOKED walk-in (no appointment, therefore no invoice) until reception resolves it.
     * Unregistered visitor (name + phone only) -> always unbooked: an appointment needs a patient account.
     *
     * @param  array{patient_id?:?int,walk_in_name?:?string,walk_in_phone?:?string,doctor_id:int,visit_reason?:?string,priority?:?string,slot_time?:?string,allow_unbooked?:bool,confirm_new_person?:bool}  $d
     * @return array{entry:OpdQueueEntry, appointment:?Appointment, booked:bool}
     */
    public function registerWalkIn(User $actor, Receptionist $rec, int $clinicId, array $d): array
    {
        $doctorId = (int) $d['doctor_id'];
        if (! $this->scope->canManageDoctor($rec, $clinicId, $doctorId)) {
            throw new BookingException('You are not allowed to register walk-ins for this doctor.', BookingException::FORBIDDEN);
        }
        $priority = $d['priority'] ?? 'normal';
        $this->assertPriority($priority);
        $reason = isset($d['visit_reason']) ? mb_substr(trim((string) $d['visit_reason']), 0, 255) : null;
        $today = ClinicTime::today()->toDateString();

        $patient = null;
        if (! empty($d['patient_id'])) {
            $patient = Patient::query()->whereIn('user_id', User::query()->where('is_active', 1)->select('id'))->find((int) $d['patient_id']);
            if (! $patient) {
                throw new BookingException('Patient not found. Please search again.');
            }
        } else {
            $name = trim((string) ($d['walk_in_name'] ?? ''));
            $phone = trim((string) ($d['walk_in_phone'] ?? ''));
            if (mb_strlen($name) < 2) {
                throw new BookingException('Enter the visitor\'s name, or search for a registered patient.');
            }
            if ($phone !== '' && empty($d['confirm_new_person']) && User::query()->where('role', User::ROLE_PATIENT)->where('phone', $phone)->where('is_active', 1)->exists()) {
                throw BookingException::conflict('A registered patient already uses this mobile number. Search for them and select them instead; if this is a different person sharing the number, tick the confirmation box.');
            }
        }

        $result = $this->booking->locked($doctorId, [$today], function () use ($actor, $rec, $clinicId, $d, $doctorId, $priority, $reason, $today, $patient) {
            if ($patient) {
                $this->assertNoActiveEntry($patient->id, $doctorId, $today);
                $same = Appointment::query()->where('patient_id', $patient->id)->where('doctor_id', $doctorId)->whereDate('appointment_date', $today)->whereIn('status', ['CONFIRMED', 'CHECKED_IN', 'IN_CONSULTATION'])->first();
                if ($same) {
                    throw BookingException::conflict('This patient already has an appointment with this doctor today at '.substr((string) $same->appointment_time, 0, 5).'. Check them in from "Expected today" instead of registering a walk-in.');
                }
                $slot = $this->pickSlot($doctorId, $clinicId, $today, $d['slot_time'] ?? null);
                if ($slot !== null) {
                    $appt = $this->booking->bookConfirmedForPatient($patient, $actor, $rec->id, [
                        'doctor_id' => $doctorId, 'clinic_id' => $clinicId, 'requested_date' => $today, 'requested_time' => $slot['start'],
                        'reason' => $d['visit_reason'] ?? null, 'consultation_mode' => 'IN_PERSON',
                    ], 'Walk-in registered by receptionist');
                    $this->meta[$appt->id] = ['visit_type' => 'WALK-IN', 'priority' => $priority, 'reason' => $reason];
                    $this->booking->changeStatus($appt, 'CHECKED_IN', $actor);
                    unset($this->meta[$appt->id]);
                    $entry = OpdQueueEntry::query()->where('appointment_id', $appt->id)->whereIn('status', self::KEY_STATUSES)->firstOrFail();

                    return ['entry' => $entry, 'appointment' => $appt->refresh(), 'booked' => true];
                }
                if (empty($d['allow_unbooked'])) {
                    throw new WalkInNoSlotException;
                }
            }
            $entry = $this->createEntry(null, [
                'clinic_id' => $clinicId, 'doctor_id' => $doctorId, 'patient_id' => $patient?->id, 'visit_type' => 'WALK-IN',
                'walk_in_name' => $patient ? null : mb_substr(trim((string) $d['walk_in_name']), 0, 150),
                'walk_in_phone' => $patient ? null : (trim((string) ($d['walk_in_phone'] ?? '')) ?: null),
                'priority' => $priority, 'reason' => $reason,
            ], $actor, 'Unbooked walk-in');

            return ['entry' => $entry, 'appointment' => null, 'booked' => false];
        });

        $this->audit->log($actor->id, 'receptionist', 'OPD_WALKIN_REGISTERED', "Token {$result['entry']->tokenLabel()}".($result['booked'] ? ' booked appt #'.$result['appointment']->id : ' unbooked'), $clinicId);

        return $result;
    }

    /** Attach a real appointment to an unbooked walk-in (only registered patients). Entry, appointment and check-in change in one transaction. */
    public function resolveUnbooked(OpdQueueEntry $entry, User $actor, Receptionist $rec, ?string $slotTime = null): OpdQueueEntry
    {
        $date = $entry->queue_date->toDateString();
        $resolved = $this->booking->locked($entry->doctor_id, [$date], function () use ($entry, $actor, $rec, $slotTime, $date) {
            $e = OpdQueueEntry::query()->lockForUpdate()->findOrFail($entry->id);
            if ($e->appointment_id !== null) {
                throw BookingException::conflict('This visit already has an appointment.');
            }
            if (! in_array($e->status, ['Waiting', 'Called', 'Skipped'], true)) {
                throw BookingException::conflict('Only a waiting visit can be given an appointment.');
            }
            $patient = $e->patient_id ? Patient::query()->whereIn('user_id', User::query()->where('is_active', 1)->select('id'))->find($e->patient_id) : null;
            if (! $patient) {
                throw new BookingException('Register this visitor as a patient first (search for them, or register them), then resolve the scheduling.');
            }
            if ($date !== ClinicTime::today()->toDateString()) {
                throw new BookingException('Only today\'s walk-ins can be resolved.');
            }
            $slot = $this->pickSlot($e->doctor_id, $e->clinic_id, $date, $slotTime);
            if ($slot === null) {
                throw new WalkInNoSlotException;
            }
            $appt = $this->booking->bookConfirmedForPatient($patient, $actor, $rec->id, [
                'doctor_id' => $e->doctor_id, 'clinic_id' => $e->clinic_id, 'requested_date' => $date, 'requested_time' => $slot['start'],
                'reason' => $e->visit_reason, 'consultation_mode' => 'IN_PERSON',
            ], 'Walk-in scheduling resolved by receptionist');
            // Link first, then check in: the status listener then finds the existing entry and does not issue a second token.
            $e->forceFill(['appointment_id' => $appt->id, 'active_key' => 'A'.$appt->id, 'status_changed_at' => now()])->save();
            $this->history($e, 'LINKED', null, null, null, null, 'Appointment '.$appt->booking_code.' booked', $actor);
            $this->booking->changeStatus($appt, 'CHECKED_IN', $actor);

            return $e->refresh();
        });
        $this->audit->log($actor->id, 'receptionist', 'OPD_WALKIN_RESOLVED', "Token {$resolved->tokenLabel()} linked to appt #{$resolved->appointment_id}", $resolved->clinic_id);

        return $resolved;
    }

    // =====================================================================================
    // Doctor / receptionist actions
    // =====================================================================================

    /** The doctor calls the next waiting patient (priority order, then arrival order). Refuses while another patient is called or in consultation. */
    public function callNext(Doctor $doctor, int $clinicId, User $actor): OpdQueueEntry
    {
        $today = ClinicTime::today()->toDateString();
        $entry = $this->booking->locked($doctor->id, [$today], function () use ($doctor, $clinicId, $actor, $today) {
            $next = $this->waitingOrdered($clinicId, $doctor->id, $today, true)->first();
            if (! $next) {
                throw new BookingException('No patients are waiting.');
            }

            return $this->transitionNow($next, 'Called', $actor, null);
        });
        $this->afterChange($entry, 'Called', $actor);

        return $entry;
    }

    public function transition(OpdQueueEntry $entry, string $to, User $actor, ?string $reason = null): OpdQueueEntry
    {
        $date = $entry->queue_date->toDateString();
        $updated = $this->booking->locked($entry->doctor_id, [$date], fn () => $this->transitionNow($entry, $to, $actor, $reason));
        $this->afterChange($updated, $to, $actor, $reason);

        return $updated;
    }

    public function changePriority(OpdQueueEntry $entry, string $priority, string $reason, User $actor): OpdQueueEntry
    {
        $this->assertPriority($priority);
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new BookingException('Please give a reason for the priority change (at least 3 characters).');
        }
        $updated = $this->booking->locked($entry->doctor_id, [$entry->queue_date->toDateString()], function () use ($entry, $priority, $reason, $actor) {
            $e = OpdQueueEntry::query()->lockForUpdate()->findOrFail($entry->id);
            if (! in_array($e->status, ['Waiting', 'Skipped'], true)) {
                throw BookingException::conflict('The priority can only be changed while the patient is waiting.');
            }
            if ($e->priority === $priority) {
                throw new BookingException('The priority is already set to that value.');
            }
            $from = $e->priority;
            $e->forceFill(['priority' => $priority, 'priority_reason' => mb_substr($reason, 0, 255)])->save();
            $this->history($e, 'PRIORITY_CHANGE', null, null, $from, $priority, $reason, $actor);

            return $e->refresh();
        });
        $this->audit->log($actor->id, $actor->role, 'OPD_PRIORITY_CHANGE', "Token {$updated->tokenLabel()} -> {$priority}: ".mb_substr($reason, 0, 200), $updated->clinic_id);

        return $updated;
    }

    /**
     * Transitions this actor may perform. A doctor who runs the front desk of a doctor-managed clinic holds the receptionist's
     * duties as well (skip / no-show / cancel / re-queue), merged with the doctor's own; every other actor is unchanged.
     *
     * @return array<string,list<string>>
     */
    public static function transitionsFor(User $actor): array
    {
        $own = self::ROLE_TRANSITIONS[$actor->role] ?? [];
        if ($actor->role === User::ROLE_DOCTOR && app(\App\Services\Clinics\FrontDesk::class)->isDeskDoctor($actor)) {
            foreach (self::ROLE_TRANSITIONS['receptionist'] as $from => $tos) {
                $own[$from] = array_values(array_unique([...($own[$from] ?? []), ...$tos]));
            }
        }

        return $own;
    }

    /** MUST run inside the doctor/day guard lock. */
    private function transitionNow(OpdQueueEntry $entry, string $to, User $actor, ?string $reason): OpdQueueEntry
    {
        $e = OpdQueueEntry::query()->lockForUpdate()->findOrFail($entry->id);
        $date = $e->queue_date->toDateString();
        $allowedByRole = self::transitionsFor($actor);
        if (! in_array($to, self::TRANSITIONS[$e->status] ?? [], true) || ! in_array($to, $allowedByRole[$e->status] ?? [], true)) {
            throw BookingException::conflict("Token {$e->tokenLabel()} cannot go from {$e->status} to {$to}.");
        }
        if ($to === 'Cancelled' && mb_strlen(trim((string) $reason)) < 3) {
            throw new BookingException('Please give a reason for cancelling (at least 3 characters).');
        }
        if (in_array($to, ['Called', 'In Consultation'], true)) {
            $busy = OpdQueueEntry::query()->where('clinic_id', $e->clinic_id)->where('doctor_id', $e->doctor_id)->where('queue_date', $date)->where('id', '<>', $e->id)
                ->whereIn('status', $to === 'Called' ? ['Called', 'In Consultation'] : ['In Consultation'])->lockForUpdate()->first();
            if ($busy) {
                throw BookingException::conflict($busy->status === 'Called' ? "Token {$busy->tokenLabel()} has already been called. Start, skip or recall it first." : "Token {$busy->tokenLabel()} is still in consultation. Complete it first.");
            }
        }
        if ($to === 'In Consultation' && $e->appointment_id === null) {
            throw new BookingException('This walk-in has no appointment yet. Ask reception to resolve the scheduling before starting the consultation.');
        }

        if ($e->appointment_id !== null) {                                       // appointment first (it fires the listener); then the entry
            $appt = Appointment::query()->lockForUpdate()->findOrFail($e->appointment_id);
            match ($to) {
                'In Consultation' => $this->booking->changeStatus($appt, 'IN_CONSULTATION', $actor),
                'Completed' => $this->booking->changeStatus($appt, 'COMPLETED', $actor),
                'Cancelled' => $this->booking->cancel($appt, $actor, $reason),
                'No Show' => $this->booking->markNoShowAfterCheckIn($appt, $actor, $reason),
                default => null,
            };
        }

        return $this->applyStatus($e->refresh(), $to, $actor, $reason, 'queue');
    }

    // =====================================================================================
    // Appointment -> queue synchronisation (called by the status listener, inside the booking transaction)
    // =====================================================================================

    public function onAppointmentStatus(int $appointmentId, string $from, string $to, ?User $actor): void
    {
        $entry = OpdQueueEntry::query()->where('appointment_id', $appointmentId)->whereIn('status', self::KEY_STATUSES)->lockForUpdate()->first();
        switch ($to) {
            case 'CHECKED_IN':
                if ($entry) {
                    return;
                }
                $a = Appointment::query()->findOrFail($appointmentId);
                $meta = $this->meta[$appointmentId] ?? [];
                $created = $this->createEntry($a, [
                    'clinic_id' => $a->clinic_id, 'doctor_id' => $a->doctor_id, 'patient_id' => $a->patient_id,
                    'visit_type' => $meta['visit_type'] ?? 'APPOINTMENT', 'priority' => $meta['priority'] ?? 'normal',
                    'reason' => $meta['reason'] ?? ($a->reason ? mb_substr((string) $a->reason, 0, 255) : null),
                ], $actor, null);
                DB::afterCommit(fn () => $this->staff->tokenIssued($created->refresh(), $created->visit_type === 'WALK-IN'));
                break;
            case 'IN_CONSULTATION':
                $entry && $this->applyStatus($entry, 'In Consultation', $actor, null, 'appointment');
                break;
            case 'COMPLETED':
                $entry && $this->applyStatus($entry, 'Completed', $actor, null, 'appointment');
                break;
            case 'CANCELLED':
                $entry && $this->applyStatus($entry, 'Cancelled', $actor, 'Appointment cancelled', 'appointment');
                break;
            case 'NO_SHOW':
                $entry && $this->applyStatus($entry, 'No Show', $actor, null, 'appointment');
                break;
        }
    }

    // =====================================================================================
    // Reading the queue
    // =====================================================================================

    /** Waiting patients of one doctor in calling order: priority rank, then token (arrival) number. */
    public function waitingOrdered(int $clinicId, int $doctorId, string $date, bool $lock = false): Collection
    {
        $q = OpdQueueEntry::query()->where('clinic_id', $clinicId)->where('doctor_id', $doctorId)->where('queue_date', $date)->where('status', 'Waiting')
            ->orderByRaw($this->rankSql())->orderBy('token_number');
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->get();
    }

    /** Everything on one day's board, with the relations the screens need. @param array<int>|null $doctorIds null = every doctor of the clinic */
    public function board(int $clinicId, ?array $doctorIds, string $date): Collection
    {
        return OpdQueueEntry::query()->where('clinic_id', $clinicId)->where('queue_date', $date)
            ->when($doctorIds !== null, fn ($q) => $q->whereIn('doctor_id', $doctorIds))
            ->with(['patient:id,full_name,patient_code', 'doctor:id,full_name', 'appointment:id,booking_code,appointment_time,status,family_member_id', 'appointment.familyMember:id,full_name'])
            ->orderByRaw($this->rankSql())->orderBy('token_number')->get();
    }

    /**
     * What a patient may see about their own token: their number, the token being served, and how many are ahead. No other patient's identity.
     *
     * @return array{token:string,status:string,doctor:string,ahead:?int,position:?int,now_serving:?string,priority:string}
     */
    public function statusFor(OpdQueueEntry $e): array
    {
        $serving = OpdQueueEntry::query()->where('clinic_id', $e->clinic_id)->where('doctor_id', $e->doctor_id)->where('queue_date', $e->queue_date->toDateString())
            ->whereIn('status', ['In Consultation', 'Called'])->orderByRaw("FIELD(status, 'In Consultation', 'Called')")->first();
        $ahead = null;
        if ($e->status === 'Waiting') {
            $order = $this->waitingOrdered($e->clinic_id, $e->doctor_id, $e->queue_date->toDateString())->pluck('id')->all();
            $ahead = max(0, (int) array_search($e->id, $order, true));
        }

        return [
            'token' => $e->tokenLabel(), 'status' => $e->status, 'doctor' => (string) ($e->doctor?->full_name ?? Doctor::query()->whereKey($e->doctor_id)->value('full_name')),
            'ahead' => $ahead, 'position' => $ahead === null ? null : $ahead + 1, 'now_serving' => $serving?->tokenLabel(), 'priority' => $e->priorityLabel(),
        ];
    }

    // =====================================================================================
    // Internals
    // =====================================================================================

    /** @return array{start:string,end:string,label:string,available:bool,reason:?string}|null */
    private function pickSlot(int $doctorId, int $clinicId, string $date, ?string $wanted): ?array
    {
        $free = array_values(array_filter($this->slots->slots($doctorId, $clinicId, $date), fn ($s) => $s['available']));
        if ($wanted !== null && $wanted !== '') {
            $m = ClinicTime::minutes($wanted);
            foreach ($free as $s) {
                if ($m !== null && $s['start'] === ClinicTime::fromMinutes($m)) {
                    return $s;
                }
            }
            throw BookingException::conflict('That time is no longer available today. Please choose another.');
        }

        return $free[0] ?? null;
    }

    /** @return list<array{start:string,label:string}> free slots today, for the "choose another slot" step */
    public function freeSlotsToday(int $doctorId, int $clinicId): array
    {
        return array_map(fn ($s) => ['start' => $s['start'], 'label' => $s['label']], array_values(array_filter($this->slots->slots($doctorId, $clinicId, ClinicTime::today()->toDateString()), fn ($s) => $s['available'])));
    }

    /** MUST run inside a transaction holding the doctor/day guard lock. */
    private function createEntry(?Appointment $appt, array $a, ?User $actor, ?string $note): OpdQueueEntry
    {
        $date = ClinicTime::today()->toDateString();
        $number = $this->tokens->next((int) $a['clinic_id'], (int) $a['doctor_id'], $date);
        $late = null;
        if ($appt) {
            $start = CarbonImmutable::parse($appt->appointment_date->toDateString().' '.$appt->appointment_time, ClinicTime::zone());
            $mins = (int) $start->diffInMinutes(ClinicTime::now(), false);
            $late = $mins > (int) config('clinicconnect.opd.late_grace_minutes', 15) ? $mins : null;
        }
        $e = new OpdQueueEntry;
        $e->forceFill([
            'appointment_id' => $appt?->id, 'patient_id' => $a['patient_id'] ?? null,
            'walk_in_name' => $a['walk_in_name'] ?? null, 'walk_in_phone' => $a['walk_in_phone'] ?? null,
            'clinic_id' => $a['clinic_id'], 'doctor_id' => $a['doctor_id'], 'visit_type' => $a['visit_type'],
            'token_number' => $number, 'queue_date' => $date, 'check_in_time' => now(), 'status' => 'Waiting', 'priority' => $a['priority'] ?? 'normal',
            'visit_reason' => $a['reason'] ?? null, 'late_minutes' => $late, 'status_changed_at' => now(), 'created_by_user_id' => $actor?->id,
            'active_key' => $this->activeKey($appt?->id, $a['patient_id'] ?? null, $a['walk_in_phone'] ?? null, (int) $a['doctor_id'], $date),
        ]);
        try {
            $e->save();
        } catch (QueryException $ex) {
            if ((int) ($ex->errorInfo[1] ?? 0) === 1062) {
                throw BookingException::conflict('This patient is already in the queue.');
            }
            throw $ex;
        }
        $this->history($e, 'ISSUED', null, 'Waiting', null, $e->priority, $note ?? ($late ? "Arrived {$late} min after the appointment time" : null), $actor);

        return $e->refresh();
    }

    private function applyStatus(OpdQueueEntry $e, string $to, ?User $actor, ?string $reason, string $via): OpdQueueEntry
    {
        if ($e->status === $to) {
            return $e;
        }
        $from = $e->status;
        $attrs = ['status' => $to, 'status_changed_at' => now()];
        match ($to) {
            'Called' => $attrs['called_at'] = now(),
            'Waiting' => $attrs['called_at'] = null,
            'In Consultation' => $attrs['consultation_started_at'] = now(),
            'Completed' => $attrs['consultation_completed_at'] = now(),
            default => null,
        };
        if (in_array($to, OpdQueueEntry::TERMINAL, true)) {
            $attrs['active_key'] = null;
        }
        $e->forceFill($attrs)->save();
        $this->history($e, 'STATUS_CHANGE', $from, $to, null, null, $reason ?? ($via === 'appointment' ? 'Appointment status changed' : null), $actor);

        return $e->refresh();
    }

    private function afterChange(OpdQueueEntry $e, string $to, User $actor, ?string $reason = null): void
    {
        $this->audit->log($actor->id, $actor->role, 'OPD_STATUS_CHANGE', "Token {$e->tokenLabel()} -> {$to}", $e->clinic_id);
        if ($to === 'Called') {
            $this->staff->tokenCalled($e);
        }
    }

    private function history(OpdQueueEntry $e, string $event, ?string $from, ?string $to, ?string $fromP, ?string $toP, ?string $reason, ?User $actor): void
    {
        $h = new OpdQueueHistory;
        $h->forceFill([
            'queue_id' => $e->id, 'event' => $event, 'from_status' => $from, 'to_status' => $to, 'from_priority' => $fromP, 'to_priority' => $toP,
            'reason' => $reason ? mb_substr($reason, 0, 255) : null, 'actor_user_id' => $actor?->id, 'actor_role' => $actor?->role, 'created_at' => now(),
        ])->save();
    }

    private function activeKey(?int $appointmentId, ?int $patientId, ?string $phone, int $doctorId, string $date): ?string
    {
        if ($appointmentId) {
            return 'A'.$appointmentId;
        }
        if ($patientId) {
            return "P{$patientId}-{$doctorId}-{$date}";
        }
        $phone = preg_replace('/\D+/', '', (string) $phone);

        return $phone !== '' ? 'U'.substr(sha1($phone), 0, 16)."-{$doctorId}-{$date}" : null;
    }

    private function assertNoActiveEntry(int $patientId, int $doctorId, string $date): void
    {
        $e = OpdQueueEntry::query()->where('patient_id', $patientId)->where('doctor_id', $doctorId)->where('queue_date', $date)->whereIn('status', self::KEY_STATUSES)->lockForUpdate()->first();
        if ($e) {
            throw BookingException::conflict('This patient is already in the queue with token '.$e->tokenLabel().' ('.$e->status.').');
        }
    }

    private function assertPriority(string $priority): void
    {
        if (! array_key_exists($priority, (array) config('clinicconnect.opd.priorities'))) {
            throw new BookingException('Choose a valid priority.');
        }
    }

    private function rankSql(): string
    {
        $cases = '';
        foreach ((array) config('clinicconnect.opd.priority_rank') as $p => $rank) {
            $cases .= ' WHEN '.DB::getPdo()->quote((string) $p).' THEN '.(int) $rank;
        }

        return "CASE priority{$cases} ELSE 99 END";
    }
}
