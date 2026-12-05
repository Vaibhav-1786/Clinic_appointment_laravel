<?php

namespace App\Services\PatientExtras;

use App\Models\Doctor;
use App\Models\Patient;
use App\Models\PatientConsent;
use App\Models\PatientConsentEvent;
use App\Models\SecondOpinionRequest;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Consent vault. Purpose-specific, recipient-specific, category-specific, time-limited and withdrawable.
 *
 * Concurrency strategy (consent withdrawal vs. protected access):
 *  - withdraw()  : one transaction, SELECT ... FOR UPDATE on the consent row, then ACTIVE -> WITHDRAWN.
 *  - readUnder() : one transaction, SELECT ... LOCK IN SHARE MODE on the SAME consent row, checks state, runs the read, logs ACCESSED, commits.
 * A withdrawal therefore waits for in-flight reads to commit, and a read that starts after the withdrawal commits is refused.
 * Honest limit: data already returned to the recipient before the withdrawal committed cannot be recalled.
 */
class ConsentService
{
    public const PURPOSES = [
        'medical_record_sharing' => 'Medical record sharing',
        'second_opinion_sharing' => 'Second-opinion record sharing',
        'document_sharing' => 'Document sharing',
        'healthcare_communication' => 'Authorized healthcare communication',
    ];

    public const CATEGORIES = ['appointment' => 'Appointment details', 'diagnosis' => 'Diagnoses', 'prescription' => 'Prescriptions', 'vital' => 'Vitals', 'document' => 'Documents'];

    public function __construct(private readonly AuditLogger $audit, private readonly PatientExtrasNotifier $notify) {}

    /** @param array{purpose:string,categories:list<string>,recipient_doctor_id:int,expires_at?:?string,second_opinion_request_id?:?int} $d */
    public function grant(Patient $patient, User $actor, array $d): PatientConsent
    {
        $this->assertOwner($patient, $actor);
        if (! isset(self::PURPOSES[$d['purpose'] ?? ''])) {
            throw ValidationException::withMessages(['purpose' => 'Choose a valid consent purpose.']);
        }
        $cats = array_values(array_unique(array_filter($d['categories'] ?? [])));
        if ($cats === [] || array_diff($cats, array_keys(self::CATEGORIES)) !== []) {
            throw ValidationException::withMessages(['categories' => 'Choose at least one valid data category.']);
        }
        $doctor = Doctor::query()->where('is_active', 1)->find($d['recipient_doctor_id'] ?? 0);
        if (! $doctor) {
            throw ValidationException::withMessages(['recipient_doctor_id' => 'Choose a valid doctor as the recipient.']);
        }
        $expires = isset($d['expires_at']) && $d['expires_at'] !== null ? CarbonImmutable::parse($d['expires_at']) : null;
        if ($expires !== null && $expires->lte(now())) {
            throw ValidationException::withMessages(['expires_at' => 'The expiry must be in the future.']);
        }

        return DB::transaction(function () use ($patient, $actor, $d, $cats, $doctor, $expires) {
            $c = PatientConsent::query()->create([
                'patient_id' => $patient->id, 'purpose' => $d['purpose'], 'data_categories' => implode(',', $cats), 'recipient_type' => 'doctor',
                'recipient_doctor_id' => $doctor->id, 'second_opinion_request_id' => $d['second_opinion_request_id'] ?? null,
                'status' => 'ACTIVE', 'effective_at' => now(), 'expires_at' => $expires,
            ]);
            $this->event($c, 'GRANTED', $actor, 'Recipient: Dr. '.$doctor->full_name.'; categories: '.implode(',', $cats));
            $this->audit->log($actor->id, $actor->role, 'CONSENT_GRANTED', "consent=#{$c->id} purpose={$c->purpose} doctor=#{$doctor->id}");

            return $c;
        });
    }

    public function withdraw(PatientConsent $consent, User $actor, ?string $reason = null): PatientConsent
    {
        return DB::transaction(function () use ($consent, $actor, $reason) {
            $c = PatientConsent::query()->whereKey($consent->id)->lockForUpdate()->firstOrFail();
            $this->assertOwnerId($c->patient_id, $actor);
            if ($c->status === 'WITHDRAWN') {
                return $c;                                         // idempotent: no second event
            }
            $c->update(['status' => 'WITHDRAWN', 'withdrawn_at' => now(), 'withdrawn_reason' => $reason ? mb_substr($reason, 0, 250) : null]);
            $this->event($c, 'WITHDRAWN', $actor, $reason ? mb_substr($reason, 0, 250) : 'Withdrawn by the patient');
            $this->audit->log($actor->id, $actor->role, 'CONSENT_WITHDRAWN', "consent=#{$c->id}");

            // A second-opinion request that depends on this consent cannot continue.
            SecondOpinionRequest::query()->where('consent_id', $c->id)->whereIn('status', ['PENDING', 'ACCEPTED'])->lockForUpdate()
                ->update(['status' => 'CANCELLED', 'open_key' => null, 'cancelled_at' => now()]);

            $doctor = $c->recipient_doctor_id ? Doctor::query()->find($c->recipient_doctor_id) : null;
            if ($doctor) {
                $this->notify->to((int) $doctor->user_id, null, 'system', 'consent_withdrawn', 'A patient withdrew sharing consent',
                    ['Access governed by consent #'.$c->id.' has ended.']);
            }

            return $c;
        });
    }

    /**
     * Runs $read ONLY while the consent is currently valid for this viewer and category (state re-checked under a shared row lock).
     *
     * @template T
     * @param callable(PatientConsent):T $read
     * @return T
     */
    public function readUnder(int $consentId, User $viewer, string $category, callable $read, string $detail = '')
    {
        // The transaction COMMITS the denial record; only afterwards do we abort (an abort inside would roll the audit trail back).
        [$allowed, $out] = DB::transaction(function () use ($consentId, $viewer, $category, $read, $detail) {
            $c = PatientConsent::query()->whereKey($consentId)->sharedLock()->first();
            $doctorId = $viewer->doctor?->id;
            $ok = $c && $viewer->is_active && $viewer->role === User::ROLE_DOCTOR && $doctorId !== null
                && (int) $c->recipient_doctor_id === (int) $doctorId
                && $c->isCurrentlyActive() && in_array($category, $c->categories(), true);
            if (! $ok) {
                if ($c) {
                    $this->event($c, 'DENIED', $viewer, 'Access refused ('.$category.'): '.$c->effectiveState());
                }
                $this->audit->log($viewer->id, $viewer->role, 'CONSENT_ACCESS_DENIED', "consent=#{$consentId} category={$category}");

                return [false, null];
            }
            $out = $read($c);
            $this->event($c, 'ACCESSED', $viewer, trim($category.' '.$detail));
            $this->audit->log($viewer->id, $viewer->role, 'CONSENT_RECORD_ACCESSED', "consent=#{$c->id} patient=#{$c->patient_id} category={$category} {$detail}");

            return [true, $out];
        });
        abort_unless($allowed, 403, 'There is no valid consent for this access.');

        return $out;
    }

    public function event(PatientConsent $c, string $event, ?User $actor, ?string $detail): void
    {
        PatientConsentEvent::query()->create(['consent_id' => $c->id, 'patient_id' => $c->patient_id, 'event' => $event, 'actor_user_id' => $actor?->id,
            'actor_role' => $actor?->role, 'detail' => $detail ? mb_substr($detail, 0, 250) : null]);
    }

    private function assertOwner(Patient $patient, User $actor): void
    {
        abort_unless($actor->is_active && $actor->role === User::ROLE_PATIENT && (int) $patient->user_id === (int) $actor->id, 403);
    }

    private function assertOwnerId(int $patientId, User $actor): void
    {
        abort_unless($actor->is_active && $actor->role === User::ROLE_PATIENT && (int) $actor->patient?->id === $patientId, 403);
    }
}
