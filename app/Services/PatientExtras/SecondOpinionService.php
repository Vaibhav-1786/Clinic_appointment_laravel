<?php

namespace App\Services\PatientExtras;

use App\Models\Appointment;
use App\Models\Diagnosis;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\SecondOpinionRecord;
use App\Models\SecondOpinionRequest;
use App\Models\User;
use App\Models\Vital;
use App\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Second-opinion workflow (an advisory record review, NOT an emergency consultation).
 *
 * Statuses (existing vocabulary preserved; only CANCELLED added):
 *   PENDING   -> ACCEPTED | DECLINED | CANCELLED
 *   ACCEPTED  -> REVIEWED | CANCELLED
 *   DECLINED, REVIEWED, CANCELLED are terminal.
 */
class SecondOpinionService
{
    public const TRANSITIONS = ['PENDING' => ['ACCEPTED', 'DECLINED', 'CANCELLED'], 'ACCEPTED' => ['REVIEWED', 'CANCELLED'], 'DECLINED' => [], 'REVIEWED' => [], 'CANCELLED' => []];
    public const CONSENT_DAYS = 30;

    public function __construct(private readonly ConsentService $consents, private readonly AuditLogger $audit, private readonly PatientExtrasNotifier $notify) {}

    /** Doctors the patient may ask: active, approved, and not the doctor who gave the original opinion. */
    public function eligibleDoctors(int $exceptDoctorId)
    {
        return Doctor::query()->where('is_active', 1)->where('verification_status', 'APPROVED')->where('id', '!=', $exceptDoctorId)->orderBy('full_name')->get();
    }

    /** @param array{appointment_id:int,target_doctor_id:int,reason:string,records?:list<string>} $d records are "type:id" strings */
    public function submit(Patient $patient, User $actor, array $d): SecondOpinionRequest
    {
        abort_unless($actor->is_active && $actor->role === User::ROLE_PATIENT && (int) $patient->user_id === (int) $actor->id, 403);
        $reason = trim((string) ($d['reason'] ?? ''));
        if (mb_strlen($reason) < 10) {
            throw ValidationException::withMessages(['reason' => 'Please describe the reason (at least 10 characters).']);
        }
        if (empty($d['consent'])) {
            throw ValidationException::withMessages(['consent' => 'You must explicitly consent to sharing the selected records with the chosen doctor.']);
        }

        try {
            return DB::transaction(function () use ($patient, $actor, $d, $reason) {
                Patient::query()->whereKey($patient->id)->lockForUpdate()->firstOrFail();      // serialises one patient's submissions
                $appt = Appointment::query()->where('patient_id', $patient->id)->find($d['appointment_id'] ?? 0);
                if (! $appt) {
                    throw ValidationException::withMessages(['appointment_id' => 'Choose one of your own appointments.']);
                }
                if ((int) $appt->doctor_id === (int) ($d['target_doctor_id'] ?? 0)) {
                    throw ValidationException::withMessages(['target_doctor_id' => 'Choose a different doctor from the one who treated you.']);
                }
                $target = $this->eligibleDoctors((int) $appt->doctor_id)->firstWhere('id', (int) ($d['target_doctor_id'] ?? 0));
                if (! $target) {
                    throw ValidationException::withMessages(['target_doctor_id' => 'This doctor is not available for second opinions.']);
                }
                $records = $this->resolveRecords($patient, $appt, (array) ($d['records'] ?? []));
                if ($records === []) {
                    throw ValidationException::withMessages(['records' => 'Select at least one record to share.']);
                }

                $req = SecondOpinionRequest::query()->create([
                    'patient_id' => $patient->id, 'appointment_id' => $appt->id, 'original_doctor_id' => $appt->doctor_id, 'target_doctor_id' => $target->id,
                    'patient_note' => $reason, 'consent_given' => 1, 'status' => 'PENDING',
                    'open_key' => 'p'.$patient->id.':d'.$target->id.':a'.$appt->id,
                ]);
                foreach ($records as [$type, $id]) {
                    SecondOpinionRecord::query()->create(['request_id' => $req->id, 'record_type' => $type, 'record_id' => $id]);
                }
                $consent = $this->consents->grant($patient, $actor, [
                    'purpose' => 'second_opinion_sharing', 'categories' => array_values(array_unique(array_column($records, 0))),
                    'recipient_doctor_id' => $target->id, 'expires_at' => now()->addDays(self::CONSENT_DAYS)->toDateTimeString(), 'second_opinion_request_id' => $req->id,
                ]);
                $req->update(['consent_id' => $consent->id]);
                $this->audit->log($actor->id, $actor->role, 'SECOND_OPINION_SUBMITTED', "request=#{$req->id} target_doctor=#{$target->id} records=".count($records));
                $this->notify->to((int) $target->user_id, null, 'system', 'second_opinion_submitted', 'New second-opinion request',
                    ['A patient asked for a second opinion and shared '.count($records).' record(s).'], 'normal', ['second_opinion', $req->id]);

                return $req;
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages(['target_doctor_id' => 'You already have an open request to this doctor for this appointment.']);
            }
            throw $e;
        }
    }

    public function accept(User $doctorUser, SecondOpinionRequest $r): SecondOpinionRequest
    {
        return $this->transition($doctorUser, $r, 'ACCEPTED', true, fn (SecondOpinionRequest $x) => ['accepted_at' => now(), 'responded_at' => null],
            'second_opinion_accepted', 'Your second-opinion request was accepted');
    }

    public function decline(User $doctorUser, SecondOpinionRequest $r, ?string $note = null): SecondOpinionRequest
    {
        return $this->transition($doctorUser, $r, 'DECLINED', true, fn () => ['open_key' => null, 'responded_at' => now(), 'opinion_text' => $note ? mb_substr($note, 0, 2000) : null],
            'second_opinion_declined', 'Your second-opinion request was declined');
    }

    public function complete(User $doctorUser, SecondOpinionRequest $r, string $opinion): SecondOpinionRequest
    {
        if (mb_strlen(trim($opinion)) < 10) {
            throw ValidationException::withMessages(['opinion_text' => 'Please write your opinion (at least 10 characters).']);
        }

        return DB::transaction(function () use ($doctorUser, $r, $opinion) {
            $x = SecondOpinionRequest::query()->whereKey($r->id)->lockForUpdate()->firstOrFail();
            // The consent must still be valid at completion (shared lock on the same row withdrawal locks).
            $c = \App\Models\PatientConsent::query()->whereKey($x->consent_id)->sharedLock()->first();
            if (! $c || ! $c->isCurrentlyActive()) {
                throw ValidationException::withMessages(['opinion_text' => 'The patient\'s consent is no longer valid, so this request cannot be completed.']);
            }

            return $this->applyTransition($doctorUser, $x, 'REVIEWED', true, ['opinion_text' => trim($opinion), 'responded_at' => now(), 'open_key' => null],
                'second_opinion_completed', 'Your second opinion is ready');
        });
    }

    public function cancel(User $patientUser, SecondOpinionRequest $r): SecondOpinionRequest
    {
        return DB::transaction(function () use ($patientUser, $r) {
            $x = SecondOpinionRequest::query()->whereKey($r->id)->lockForUpdate()->firstOrFail();
            abort_unless($patientUser->role === User::ROLE_PATIENT && (int) $patientUser->patient?->id === (int) $x->patient_id, 403);
            if ($x->status !== 'PENDING') {
                throw ValidationException::withMessages(['status' => 'Only pending requests can be cancelled.']);
            }
            $x->update(['status' => 'CANCELLED', 'open_key' => null, 'cancelled_at' => now()]);
            if ($x->consent_id) {
                $c = \App\Models\PatientConsent::query()->find($x->consent_id);
                $c && $this->consents->withdraw($c, $patientUser, 'Request cancelled by the patient');
            }
            $this->audit->log($patientUser->id, $patientUser->role, 'SECOND_OPINION_CANCELLED', "request=#{$x->id}");

            return $x->refresh();
        });
    }

    /**
     * What the target doctor may read: ONLY the records the patient selected, ONLY while the request is ACCEPTED, and ONLY under a currently valid consent.
     *
     * @return array{diagnoses:list<array>,prescriptions:list<array>,vitals:list<array>,appointments:list<array>}
     */
    public function recordsFor(User $doctorUser, SecondOpinionRequest $r): array
    {
        abort_unless($doctorUser->doctor && (int) $doctorUser->doctor->id === (int) $r->target_doctor_id && $r->status === 'ACCEPTED' && $r->consent_id, 403);
        $sel = SecondOpinionRecord::query()->where('request_id', $r->id)->get()->groupBy('record_type')->map(fn ($g) => $g->pluck('record_id')->all());
        $out = ['diagnoses' => [], 'prescriptions' => [], 'vitals' => [], 'appointments' => []];

        foreach (['diagnosis', 'prescription', 'vital', 'appointment'] as $cat) {
            if (empty($sel[$cat])) {
                continue;
            }
            $this->consents->readUnder((int) $r->consent_id, $doctorUser, $cat, function () use ($cat, $sel, $r, &$out) {
                $ids = $sel[$cat];
                match ($cat) {
                    'diagnosis' => $out['diagnoses'] = Diagnosis::query()->where('patient_id', $r->patient_id)->whereIn('id', $ids)->get()->map(fn ($x) => ['text' => $x->diagnosis_text, 'appointment_id' => $x->appointment_id])->all(),
                    'prescription' => $out['prescriptions'] = Prescription::query()->with('prescriptionItems')->where('patient_id', $r->patient_id)->whereIn('id', $ids)->get()
                        ->map(fn ($x) => ['date' => (string) $x->prescription_date, 'diagnosis' => $x->diagnosis_text, 'items' => $x->prescriptionItems->map(fn ($i) => trim($i->medicine_name.' '.$i->dosage.' '.$i->frequency.' '.$i->duration))->all()])->all(),
                    'vital' => $out['vitals'] = Vital::query()->where('patient_id', $r->patient_id)->whereIn('id', $ids)->get()
                        ->map(fn ($x) => ['bp' => $x->blood_pressure, 'pulse' => $x->pulse, 'spo2' => $x->spo2, 'weight_kg' => $x->weight_kg, 'sugar' => $x->blood_sugar, 'temp_f' => $x->temperature_f])->all(),
                    'appointment' => $out['appointments'] = Appointment::query()->where('patient_id', $r->patient_id)->whereIn('id', $ids)->get()->map(fn ($x) => ['date' => (string) $x->appointment_date, 'status' => $x->status])->all(),
                };
            }, 'request #'.$r->id);
        }

        return $out;
    }

    private function transition(User $doctorUser, SecondOpinionRequest $r, string $to, bool $byTarget, callable $extra, string $notifyType, string $notifyTitle): SecondOpinionRequest
    {
        return DB::transaction(function () use ($doctorUser, $r, $to, $byTarget, $extra, $notifyType, $notifyTitle) {
            $x = SecondOpinionRequest::query()->whereKey($r->id)->lockForUpdate()->firstOrFail();

            return $this->applyTransition($doctorUser, $x, $to, $byTarget, $extra($x), $notifyType, $notifyTitle);
        });
    }

    private function applyTransition(User $doctorUser, SecondOpinionRequest $x, string $to, bool $byTarget, array $attrs, string $notifyType, string $notifyTitle): SecondOpinionRequest
    {
        abort_unless($doctorUser->is_active && $doctorUser->doctor && (int) $doctorUser->doctor->id === (int) $x->target_doctor_id, 403);
        if (! in_array($to, self::TRANSITIONS[$x->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => "A {$x->status} request cannot become {$to}."]);
        }
        $x->update(['status' => $to] + $attrs);
        $this->audit->log($doctorUser->id, $doctorUser->role, 'SECOND_OPINION_'.$to, "request=#{$x->id}");
        $patientUser = Patient::query()->find($x->patient_id)?->user_id;
        if ($patientUser) {
            $this->notify->to((int) $patientUser, null, 'system', $notifyType, $notifyTitle, ['Request #'.$x->id.' is now '.$to.'.'], 'normal', ['second_opinion', $x->id], ['second_opinion_'.$to, $x->id]);
        }

        return $x->refresh();
    }

    /** @param list<string> $raw "type:id" @return list<array{0:string,1:int}> only records of THIS patient that belong to the same person (family attribution) as the appointment */
    private function resolveRecords(Patient $patient, Appointment $appt, array $raw): array
    {
        $out = [];
        $sameSubject = fn ($q) => $q->whereHas('appointment', fn ($a) => $a->where('patient_id', $patient->id)->where('family_member_id', $appt->family_member_id)
            ->when($appt->family_member_id === null, fn ($b) => $b->whereNull('family_member_id')));
        foreach (array_unique($raw) as $item) {
            [$type, $id] = array_pad(explode(':', (string) $item, 2), 2, null);
            $id = (int) $id;
            $ok = match ($type) {
                'appointment' => Appointment::query()->where('patient_id', $patient->id)->where('id', $id)->where('id', $appt->id)->exists(),
                'diagnosis' => $sameSubject(Diagnosis::query()->where('patient_id', $patient->id)->where('id', $id))->exists(),
                'prescription' => $sameSubject(Prescription::query()->where('patient_id', $patient->id)->where('id', $id)->where('status', 'finalized'))->exists(),
                'vital' => $sameSubject(Vital::query()->where('patient_id', $patient->id)->where('id', $id))->exists(),
                default => false,
            };
            if (! $ok) {
                throw ValidationException::withMessages(['records' => 'One of the selected records is not yours, or belongs to a different person than this appointment.']);
            }
            $out[] = [$type, $id];
        }

        return $out;
    }
}
