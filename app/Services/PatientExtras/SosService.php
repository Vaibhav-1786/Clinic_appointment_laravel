<?php

namespace App\Services\PatientExtras;

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\SosAlert;
use App\Models\SosAlertEvent;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Clinics\FrontDesk;
use Illuminate\Support\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * In-app assistance request. It does NOT dispatch an ambulance, does NOT contact emergency services and does NOT guarantee a response.
 * No location is collected (the latitude/longitude columns are intentionally left unused).
 * Statuses: SENT -> ACKNOWLEDGED | RESOLVED | CANCELLED ; ACKNOWLEDGED -> RESOLVED | CANCELLED. RESOLVED/CANCELLED are terminal.
 * One OPEN request per patient (unique open_key) => double taps and concurrent submissions create exactly one row.
 */
class SosService
{
    /** History event written (only) when not a single in-app alert could be delivered to clinic staff. */
    public const ALERT_FAILED = 'STAFF_ALERT_FAILED';

    public const TRANSITIONS = ['SENT' => ['ACKNOWLEDGED', 'RESOLVED', 'CANCELLED'], 'ACKNOWLEDGED' => ['RESOLVED', 'CANCELLED'], 'RESOLVED' => [], 'CANCELLED' => []];

    public function __construct(private readonly AuditLogger $audit, private readonly PatientExtrasNotifier $notify) {}

    /** Appointment statuses that do NOT establish a patient<->clinic relationship for an assistance request. */
    private const NON_RELATIONSHIP_APPOINTMENT_STATUSES = ['CANCELLED'];

    /**
     * The clinics a patient may address an assistance request to: active clinics where the patient has (or had) a real, non-cancelled
     * appointment. Most recent appointment first. This is the ONLY clinic association the application can verify (patients carry no
     * clinic of their own), so a request can never be attached to a clinic the patient has no relationship with.
     *
     * @return Collection<int,Clinic>
     */
    public function clinicsFor(Patient $patient): Collection
    {
        $latest = Appointment::query()->where('patient_id', $patient->id)->whereNotNull('clinic_id')
            ->whereNotIn('status', self::NON_RELATIONSHIP_APPOINTMENT_STATUSES)
            ->selectRaw('clinic_id, MAX(appointment_date) AS last_date, MAX(id) AS last_id')->groupBy('clinic_id')
            ->orderByDesc('last_date')->orderByDesc('last_id')->pluck('clinic_id');
        if ($latest->isEmpty()) {
            return collect();
        }
        $clinics = Clinic::query()->whereIn('id', $latest)->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'active'))->get(['id', 'name'])->keyBy('id');

        return $latest->map(fn ($id) => $clinics->get($id))->filter()->values();
    }

    /** The patient's open (SENT / ACKNOWLEDGED) request, if any. */
    public function openFor(Patient $patient): ?SosAlert
    {
        return SosAlert::query()->where('patient_id', $patient->id)->whereIn('status', ['SENT', 'ACKNOWLEDGED'])->first();
    }

    /**
     * Create an in-app assistance request for the patient.
     *
     * Clinic: taken from an explicitly validated context. $clinicId (when given) must be one of clinicsFor(); when it is omitted the
     * patient must have exactly ONE eligible clinic, otherwise they are asked to choose. With no eligible clinic nothing is created.
     * A clinic whose front desk has nobody to receive the request (no active receptionist, or no active doctor in a doctor-managed
     * clinic) is refused up-front rather than pretending the request was delivered.
     *
     * Notification: the request row is the source of truth for staff (their page lists it), but "saved" is never reported as
     * "staff were alerted": the result says how many in-app alerts were really delivered, and a total failure is written to the request
     * history and the audit log.
     *
     * @return array{alert:SosAlert,created:bool,notified:int,recipients:int}
     */
    public function create(Patient $patient, User $actor, ?string $note = null, ?int $clinicId = null): array
    {
        abort_unless($actor->is_active && $actor->role === User::ROLE_PATIENT && (int) $patient->user_id === (int) $actor->id, 403);

        // One open request per patient: a repeat submission is reported as such (and never needs a clinic choice again).
        if ($existing = $this->openFor($patient)) {
            return ['alert' => $existing, 'created' => false, 'notified' => 0, 'recipients' => 0];
        }

        $clinicId = $this->resolveClinic($patient, $clinicId);
        $recipients = $this->notify->frontDesk($clinicId);
        if ($recipients === []) {
            throw ValidationException::withMessages(['clinic_id' => 'This clinic has no front-desk staff available to receive in-app requests right now, so nothing was sent. Please contact the clinic directly. In an emergency, call your local emergency number.']);
        }

        try {
            $alert = DB::transaction(function () use ($patient, $actor, $clinicId, $note) {
                $a = SosAlert::query()->create(['patient_id' => $patient->id, 'clinic_id' => $clinicId, 'status' => 'SENT', 'open_key' => 'p'.$patient->id, 'note' => $note ? mb_substr(trim($note), 0, 250) : null]);
                $this->event($a, 'CREATED', $actor, $a->note);
                $this->audit->log($actor->id, $actor->role, 'SOS_CREATED', "sos=#{$a->id} clinic={$clinicId}", $clinicId);

                return $a;
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {   // lost a race with a concurrent submission: reuse the winner
                return ['alert' => SosAlert::query()->where('open_key', 'p'.$patient->id)->firstOrFail(), 'created' => false, 'notified' => 0, 'recipients' => 0];
            }
            throw $e;
        }

        $notified = 0;
        foreach ($recipients as $uid) {
            $r = $this->notify->to($uid, $clinicId, 'emergency', 'sos_created', 'Patient assistance request', [
                'A patient sent an in-app assistance request. This is not an emergency-services call.', 'Please follow up with the patient directly.',
            ], 'urgent', ['sos_alert', $alert->id], null, ['in_app'], true);
            if (($r['in_app'] ?? null) === 'SENT') {
                $notified++;
            }
        }
        if ($notified === 0) {
            $this->recordAlertFailure($alert, $actor, count($recipients));
        }

        return ['alert' => $alert, 'created' => true, 'notified' => $notified, 'recipients' => count($recipients)];
    }

    private function resolveClinic(Patient $patient, ?int $clinicId): int
    {
        $eligible = $this->clinicsFor($patient);
        if ($eligible->isEmpty()) {
            throw ValidationException::withMessages(['clinic_id' => 'You need an appointment with a clinic before you can send an in-app assistance request, so nothing was sent. In an emergency, call your local emergency number.']);
        }
        if ($clinicId !== null) {
            if (! $eligible->contains('id', $clinicId)) {
                throw ValidationException::withMessages(['clinic_id' => 'Please choose one of your clinics from the list.']);
            }

            return $clinicId;
        }
        if ($eligible->count() > 1) {
            throw ValidationException::withMessages(['clinic_id' => 'You have appointments at more than one clinic. Please choose which clinic this request is for.']);
        }

        return (int) $eligible->first()->id;
    }

    /** The request exists and is visible on the clinic's desk, but no in-app alert reached anybody: say so in the history and the audit log. */
    private function recordAlertFailure(SosAlert $alert, User $patientUser, int $recipients): void
    {
        try {
            $this->event($alert, self::ALERT_FAILED, $patientUser, "0 of {$recipients} in-app alerts delivered");
            $this->audit->log($patientUser->id, $patientUser->role, 'SOS_ALERT_FAILED', "sos=#{$alert->id} recipients={$recipients} delivered=0", $alert->clinic_id);
        } catch (\Throwable $e) {
            Log::error('Assistance request alert failure could not be recorded', ['exception' => $e::class]);
        }
    }

    /** True when the request's history says no staff alert was delivered. */
    public function alertFailed(SosAlert $a): bool
    {
        return $a->events->contains('event', self::ALERT_FAILED);
    }

    public function acknowledge(SosAlert $a, User $staff, ?string $note = null): SosAlert
    {
        return $this->staffTransition($a, $staff, 'ACKNOWLEDGED', $note);
    }

    public function resolve(SosAlert $a, User $staff, ?string $note = null): SosAlert
    {
        return $this->staffTransition($a, $staff, 'RESOLVED', $note);
    }

    public function cancel(SosAlert $a, User $patientUser): SosAlert
    {
        return DB::transaction(function () use ($a, $patientUser) {
            $x = SosAlert::query()->whereKey($a->id)->lockForUpdate()->firstOrFail();
            abort_unless($patientUser->role === User::ROLE_PATIENT && (int) $patientUser->patient?->id === (int) $x->patient_id, 403);
            $this->guard($x, 'CANCELLED');
            $x->update(['status' => 'CANCELLED', 'open_key' => null, 'cancelled_at' => now()]);
            $this->event($x, 'CANCELLED', $patientUser, null);
            $this->audit->log($patientUser->id, $patientUser->role, 'SOS_CANCELLED', "sos=#{$x->id}", $x->clinic_id);

            return $x->refresh();
        });
    }

    /**
     * Front-desk staff of the alert's own clinic (the session clinic) and nobody else; other clinics' staff are refused.
     * FrontDesk decides who that is: a receptionist of a clinic that uses receptionists, or - in a clinic configured as
     * "no receptionist" - an active doctor of that clinic (and then its receptionist accounts lose the duty).
     */
    public function staffMay(User $u, SosAlert $a): bool
    {
        $desk = app(FrontDesk::class);
        if (! $u->is_active || $a->clinic_id === null || $desk->sessionClinicId() !== (int) $a->clinic_id) {
            return false;
        }
        $actor = $desk->actor($u, (int) $a->clinic_id);

        return $actor !== null && (int) $actor->clinic_id === (int) $a->clinic_id;
    }

    private function staffTransition(SosAlert $a, User $staff, string $to, ?string $note): SosAlert
    {
        return DB::transaction(function () use ($a, $staff, $to, $note) {
            $x = SosAlert::query()->whereKey($a->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->staffMay($staff, $x), 403);
            $this->guard($x, $to);
            $now = now();
            $x->update($to === 'ACKNOWLEDGED'
                ? ['status' => $to, 'acknowledged_by_user_id' => $staff->id, 'acknowledged_at' => $now]
                : ['status' => $to, 'resolved_by_user_id' => $staff->id, 'resolved_at' => $now, 'open_key' => null]);
            $this->event($x, $to, $staff, $note);
            $this->audit->log($staff->id, $staff->role, 'SOS_'.$to, "sos=#{$x->id}", $x->clinic_id);
            $pu = Patient::query()->find($x->patient_id)?->user_id;
            if ($pu) {
                $this->notify->to((int) $pu, $x->clinic_id, 'emergency', 'sos_'.strtolower($to), 'Your assistance request was '.strtolower($to),
                    ['Clinic staff updated your in-app request. If you need urgent help, contact your local emergency services directly.'], 'high', ['sos_alert', $x->id], ['sos_'.$to, $x->id], ['in_app'], true);
            }

            return $x->refresh();
        });
    }

    private function guard(SosAlert $x, string $to): void
    {
        if (! in_array($to, self::TRANSITIONS[$x->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => "A {$x->status} request cannot become {$to}."]);
        }
    }

    private function event(SosAlert $a, string $event, User $u, ?string $note): void
    {
        SosAlertEvent::query()->create(['sos_alert_id' => $a->id, 'event' => $event, 'actor_user_id' => $u->id, 'actor_role' => $u->role, 'note' => $note ? mb_substr($note, 0, 250) : null]);
    }
}
