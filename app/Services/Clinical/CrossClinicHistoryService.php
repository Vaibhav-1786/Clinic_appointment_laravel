<?php

namespace App\Services\Clinical;

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\CrossClinicAccessLog;
use App\Models\Diagnosis;
use App\Models\PatientConsent;
use App\Models\Prescription;
use App\Models\User;
use App\Models\Vital;
use App\Services\PatientExtras\ConsentService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Cross-clinic patient history for ONE doctor, ONE consent.
 *  - Consent (purpose medical_record_sharing, recipient = this doctor, ACTIVE, not expired, category granted) is re-checked under a row lock
 *    for EVERY category read (ConsentService::readUnder), so a withdrawal that commits first always wins.
 *  - Only categories the patient granted AND that this service knows how to disclose are returned: appointment, diagnosis, prescription, vital.
 *    Consultation notes, allergies, documents, messages and billing are never part of it.
 *  - Only the account holder's OWN records (family_member_id IS NULL). A relative's records are never shared by the account holder's consent.
 *  - Both the viewer's clinic and each source clinic must participate (clinics.cross_clinic_sharing).
 *  - Every attempt, granted or denied, is written to cross_clinic_access_logs (viewer, clinic, patient, source clinic, category, time).
 */
class CrossClinicHistoryService
{
    public const PURPOSE = 'medical_record_sharing';
    public const CATEGORIES = ['appointment', 'diagnosis', 'prescription', 'vital'];

    public function __construct(private readonly ConsentService $consents) {}

    /** Consents currently usable by this doctor. @return Collection<int,PatientConsent> */
    public function usableConsents(User $viewer): Collection
    {
        $doctorId = $viewer->doctor?->id;
        if (! $viewer->is_active || $viewer->role !== User::ROLE_DOCTOR || ! $doctorId) {
            return collect();
        }

        return PatientConsent::query()->with('patient:id,full_name,patient_code')
            ->where('recipient_doctor_id', $doctorId)->where('purpose', self::PURPOSE)->orderByDesc('id')->get()
            ->filter(fn (PatientConsent $c) => $c->isCurrentlyActive())->values();
    }

    /**
     * @return array{consent: PatientConsent, sections: array<string, list<array<string,mixed>>>, categories: list<string>}
     */
    public function history(User $viewer, PatientConsent $consent): array
    {
        $viewerClinicId = (int) (request()->hasSession() ? request()->session()->get('auth.clinic_id') : 0);
        $doctorId = $viewer->doctor?->id;

        $this->assertViewerClinicParticipates($viewer, $consent, $viewerClinicId);

        $sections = [];
        $granted = array_values(array_intersect($consent->categories(), self::CATEGORIES));
        foreach ($granted as $category) {
            try {
                $sections[$category] = $this->consents->readUnder($consent->id, $viewer, $category, function (PatientConsent $c) use ($category, $viewer, $doctorId, $viewerClinicId) {
                    $rows = $this->load($category, (int) $c->patient_id);
                    foreach ($rows->groupBy('source_clinic_id') as $clinicId => $group) {
                        $this->log($viewer, $doctorId, $viewerClinicId, $c, (int) $clinicId, $category, 'granted', null, $group->count());
                    }
                    if ($rows->isEmpty()) {
                        $this->log($viewer, $doctorId, $viewerClinicId, $c, null, $category, 'granted', null, 0);
                    }

                    return $rows->all();
                }, 'cross-clinic view');
            } catch (HttpException $e) {
                $this->log($viewer, $doctorId, $viewerClinicId, $consent, null, $category, 'denied', $this->denialReason($consent->id, $doctorId), 0);
                throw $e;
            }
        }

        return ['consent' => $consent, 'sections' => $sections, 'categories' => $granted];
    }

    private function assertViewerClinicParticipates(User $viewer, PatientConsent $consent, int $viewerClinicId): void
    {
        $ok = $viewerClinicId > 0 && Clinic::query()->whereKey($viewerClinicId)->where('cross_clinic_sharing', true)->exists();
        if (! $ok) {
            $this->log($viewer, $viewer->doctor?->id, $viewerClinicId ?: null, $consent, null, 'all', 'denied', 'clinic_not_participating', 0);
            abort(403, 'Your clinic is not participating in cross-clinic record sharing.');
        }
    }

    private function denialReason(int $consentId, ?int $doctorId): string
    {
        $c = PatientConsent::query()->find($consentId);
        if (! $c || (int) $c->recipient_doctor_id !== (int) $doctorId) {
            return 'not_recipient';
        }

        return match (true) {
            $c->status === 'WITHDRAWN' => 'consent_withdrawn',
            $c->expires_at !== null && $c->expires_at->isPast() => 'consent_expired',
            default => 'consent_not_valid',
        };
    }

    /** @return Collection<int, array<string,mixed>> each row carries source_clinic_id, source_clinic and a record date. */
    private function load(string $category, int $patientId): Collection
    {
        $participating = Clinic::query()->where('cross_clinic_sharing', true)->pluck('name', 'id');

        $stamp = function (Collection $rows, callable $clinicOf) use ($participating) {
            return $rows->map(function ($r) use ($clinicOf, $participating) {
                $r['source_clinic_id'] = (int) $clinicOf($r);

                return $r;
            })->filter(fn ($r) => $participating->has($r['source_clinic_id']))->map(function ($r) use ($participating) {
                $r['source_clinic'] = $participating[$r['source_clinic_id']];

                return $r;
            })->values();
        };

        return match ($category) {
            'appointment' => $stamp(Appointment::query()->with('doctor:id,full_name')->where('patient_id', $patientId)->whereNull('family_member_id')
                ->whereIn('status', ['COMPLETED', 'IN_CONSULTATION', 'CHECKED_IN', 'CONFIRMED'])->orderByDesc('appointment_date')->limit(50)->get()
                ->map(fn ($a) => ['date' => $a->appointment_date?->format('Y-m-d'), 'doctor' => $a->doctor?->full_name, 'status' => $a->status, 'clinic_id' => $a->clinic_id]), fn ($r) => $r['clinic_id']),
            'diagnosis' => $stamp(Diagnosis::query()->with('appointment:id,clinic_id,appointment_date')->where('patient_id', $patientId)->whereNull('family_member_id')->orderByDesc('id')->limit(50)->get()
                ->map(fn ($d) => ['date' => $d->appointment?->appointment_date?->format('Y-m-d'), 'text' => $d->diagnosis_text, 'icd' => $d->icd_code, 'primary' => (bool) $d->is_primary, 'clinic_id' => $d->appointment?->clinic_id]), fn ($r) => $r['clinic_id']),
            'prescription' => $stamp(Prescription::query()->with('prescriptionItems', 'doctor:id,full_name')->where('patient_id', $patientId)->whereNull('family_member_id')->whereIn('status', ['finalized', 'cancelled'])->orderByDesc('id')->limit(30)->get()
                ->map(fn ($p) => ['date' => $p->prescription_date?->format('Y-m-d'), 'doctor' => $p->doctor?->full_name, 'status' => $p->status, 'medicines' => $p->prescriptionItems->pluck('medicine_name')->all(), 'clinic_id' => $p->clinic_id]), fn ($r) => $r['clinic_id']),
            'vital' => $stamp(Vital::query()->with('appointment:id,clinic_id')->where('patient_id', $patientId)->whereNull('family_member_id')->whereNotNull('appointment_id')->orderByDesc('recorded_at')->limit(30)->get()
                ->map(fn ($v) => ['date' => $v->recorded_at?->format('Y-m-d'), 'bp' => $v->blood_pressure, 'pulse' => $v->pulse, 'temp_f' => $v->temperature_f, 'spo2' => $v->spo2, 'weight' => $v->weight_kg, 'clinic_id' => $v->appointment?->clinic_id]), fn ($r) => $r['clinic_id']),
            default => collect(),
        };
    }

    private function log(User $viewer, ?int $doctorId, ?int $viewerClinicId, PatientConsent $c, ?int $sourceClinicId, string $category, string $outcome, ?string $reason, int $count): void
    {
        // A denial happens outside readUnder's transaction, so it is committed even though the request then aborts.
        DB::transaction(fn () => CrossClinicAccessLog::query()->create([
            'viewer_user_id' => $viewer->id, 'viewer_doctor_id' => $doctorId, 'viewer_clinic_id' => $viewerClinicId, 'patient_id' => $c->patient_id,
            'consent_id' => $c->id, 'source_clinic_id' => $sourceClinicId, 'category' => $category, 'outcome' => $outcome, 'reason' => $reason, 'record_count' => $count,
        ]));
    }
}
