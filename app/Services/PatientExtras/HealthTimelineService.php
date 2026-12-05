<?php

namespace App\Services\PatientExtras;

use App\Models\Appointment;
use App\Models\Diagnosis;
use App\Models\Document;
use App\Models\Followup;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\Vital;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Read-only chronological view over EXISTING clinical records (nothing is copied or duplicated).
 *
 * Attribution rule (approved): a clinical record belongs to a person ONLY when it traces to an appointment whose family_member_id is that person
 * (NULL = the account holder). Records that cannot be traced to an appointment (e.g. readings the patient typed in themselves) are never shown,
 * in any person's timeline, and are only COUNTED so the page can say history is unavailable. Consultation notes and SOAP notes are never listed
 * (no patient-disclosure policy exists yet; deferred item "patient-visible consultation notes" is untouched).
 */
class HealthTimelineService
{
    public const TYPES = ['appointment' => 'Appointments', 'diagnosis' => 'Diagnoses', 'prescription' => 'Prescriptions', 'vital' => 'Vitals', 'followup' => 'Follow-ups', 'document' => 'Insurance documents'];
    private const CAP = 400;

    /** @param array{from?:?string,to?:?string,types?:list<string>} $f */
    public function page(Patient $patient, ?int $familyMemberId, array $f, int $page, int $perPage = 15): LengthAwarePaginator
    {
        $all = $this->events($patient, $familyMemberId, $f)->sortByDesc(fn ($e) => $e['at'].'#'.$e['sort'])->values();

        return new LengthAwarePaginator($all->forPage($page, $perPage)->values(), $all->count(), $perPage, $page, ['path' => request()->url(), 'query' => request()->query()]);
    }

    /** Records that exist for the account but cannot be attributed to a person (so they are hidden everywhere). */
    public function unattributableCount(Patient $patient): int
    {
        return Vital::query()->where('patient_id', $patient->id)->whereNull('appointment_id')->count();
    }

    /** @return Collection<int,array{at:string,sort:int,type:string,title:string,detail:?string,ref:string}> */
    public function events(Patient $patient, ?int $familyMemberId, array $f): Collection
    {
        $types = array_values(array_intersect($f['types'] ?? [], array_keys(self::TYPES))) ?: array_keys(self::TYPES);
        $from = ! empty($f['from']) ? $f['from'].' 00:00:00' : null;
        $to = ! empty($f['to']) ? $f['to'].' 23:59:59' : null;
        $range = fn ($q, string $col) => $q->when($from, fn ($x) => $x->where($col, '>=', $from))->when($to, fn ($x) => $x->where($col, '<=', $to));
        $subject = fn ($a) => $familyMemberId === null ? $a->whereNull('family_member_id') : $a->where('family_member_id', $familyMemberId);
        $onSubjectAppt = fn ($q) => $q->whereHas('appointment', fn ($a) => $subject($a->where('patient_id', $patient->id)));
        $out = collect();

        if (in_array('appointment', $types, true)) {
            $range($subject(Appointment::query()->where('patient_id', $patient->id)->with('doctor')), 'appointment_date')->orderByDesc('appointment_date')->limit(self::CAP)->get()->each(fn ($a) => $out->push([
                'at' => (string) $a->appointment_date->toDateString().' '.substr((string) ($a->appointment_time ?? '00:00:00'), 0, 8), 'sort' => $a->id, 'type' => 'appointment',
                'title' => 'Appointment ('.str_replace('_', ' ', strtolower((string) $a->status)).')', 'detail' => $a->doctor ? 'Dr. '.$a->doctor->full_name : null, 'ref' => 'appointment:'.$a->id]));
        }
        if (in_array('diagnosis', $types, true)) {
            $range($onSubjectAppt(Diagnosis::query()->where('patient_id', $patient->id)->with('appointment')), 'created_at')->limit(self::CAP)->get()->each(fn ($d) => $out->push([
                'at' => (string) $d->created_at, 'sort' => $d->id, 'type' => 'diagnosis', 'title' => 'Diagnosis recorded', 'detail' => $d->diagnosis_text, 'ref' => 'diagnosis:'.$d->id]));
        }
        if (in_array('prescription', $types, true)) {
            $range($onSubjectAppt(Prescription::query()->where('patient_id', $patient->id)->where('status', 'finalized')->with('prescriptionItems')), 'prescription_date')->limit(self::CAP)->get()->each(fn ($p) => $out->push([
                'at' => substr((string) $p->prescription_date, 0, 10).' 00:00:00', 'sort' => $p->id, 'type' => 'prescription', 'title' => 'Prescription issued',
                'detail' => $p->prescriptionItems->pluck('medicine_name')->implode(', ') ?: null, 'ref' => 'prescription:'.$p->id]));
        }
        if (in_array('vital', $types, true)) {
            $range($onSubjectAppt(Vital::query()->where('patient_id', $patient->id)->whereNotNull('appointment_id')), 'recorded_at')->limit(self::CAP)->get()->each(fn ($v) => $out->push([
                'at' => (string) ($v->recorded_at ?? $v->created_at), 'sort' => $v->id, 'type' => 'vital', 'title' => 'Vitals recorded at a visit',
                'detail' => collect(['BP '.$v->blood_pressure => $v->blood_pressure, 'Pulse '.$v->pulse => $v->pulse, 'SpO2 '.$v->spo2.'%' => $v->spo2])->filter()->keys()->implode(' · ') ?: null, 'ref' => 'vital:'.$v->id]));
        }
        if (in_array('followup', $types, true)) {
            $range($onSubjectAppt(Followup::query()->where('patient_id', $patient->id)), 'followup_date')->limit(self::CAP)->get()->each(fn ($x) => $out->push([
                'at' => substr((string) $x->followup_date, 0, 10).' 00:00:00', 'sort' => $x->id, 'type' => 'followup', 'title' => 'Follow-up ('.$x->status.')', 'detail' => $x->reason, 'ref' => 'followup:'.$x->id]));
        }
        if (in_array('document', $types, true)) {
            $q = Document::query()->where('patient_id', $patient->id)->whereNotNull('insurance_profile_id')->where('is_latest', 1)
                ->whereHas('insuranceProfile', fn ($p) => $familyMemberId === null ? $p->whereNull('family_member_id') : $p->where('family_member_id', $familyMemberId));
            $range($q, 'created_at')->limit(self::CAP)->get()->each(fn ($d) => $out->push([
                'at' => (string) $d->created_at, 'sort' => $d->id, 'type' => 'document', 'title' => 'Insurance document added', 'detail' => InsuranceDocumentService::TYPES[$d->doc_type] ?? null, 'ref' => 'document:'.$d->id]));
        }

        return $out;
    }
}
