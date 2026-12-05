<?php

namespace App\Services\Clinical;

use App\Models\Appointment;
use App\Models\Diagnosis;
use App\Models\Doctor;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class DiagnosisService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{diagnosis_text:string, icd_code?:?string, is_primary?:bool} $d */
    public function add(Appointment $appointment, Doctor $doctor, User $actor, array $d): Diagnosis
    {
        return DB::transaction(function () use ($appointment, $doctor, $actor, $d) {
            $appt = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $this->assertOwnsAndEditable($appt, $doctor);
            if ($appt->diagnoses()->count() >= 20) {
                throw new ClinicalException('An appointment can have at most 20 diagnoses.');
            }
            $primary = (bool) ($d['is_primary'] ?? false) || ! $appt->diagnoses()->exists();   // the first diagnosis is primary by default
            if ($primary) {
                $appt->diagnoses()->update(['is_primary' => false]);
            }
            $dx = new Diagnosis([
                'appointment_id' => $appt->id, 'doctor_id' => $doctor->id, 'patient_id' => $appt->patient_id,
                'diagnosis_text' => trim($d['diagnosis_text']), 'icd_code' => ($d['icd_code'] ?? null) ? strtoupper(trim($d['icd_code'])) : null,
                'is_primary' => $primary,
            ]);
            $dx->forceFill(['family_member_id' => $appt->family_member_id])->save();     // M6c: attribute to who actually received care
            $this->audit->log($actor->id, $actor->role, 'DIAGNOSIS_ADDED', "diagnosis_id={$dx->id} appointment_id={$appt->id}");

            return $dx;
        });
    }

    public function update(Diagnosis $diagnosis, Doctor $doctor, User $actor, array $d): Diagnosis
    {
        return DB::transaction(function () use ($diagnosis, $doctor, $actor, $d) {
            $appt = Appointment::query()->whereKey($diagnosis->appointment_id)->lockForUpdate()->firstOrFail();
            $this->assertOwnsAndEditable($appt, $doctor);
            $dx = Diagnosis::query()->whereKey($diagnosis->id)->lockForUpdate()->firstOrFail();
            if ((int) $dx->doctor_id !== (int) $doctor->id) {
                throw new ClinicalException('Only the doctor who recorded a diagnosis can change it.', ClinicalException::FORBIDDEN);
            }
            $primary = (bool) ($d['is_primary'] ?? $dx->is_primary);
            if ($primary && ! $dx->is_primary) {
                Diagnosis::query()->where('appointment_id', $dx->appointment_id)->update(['is_primary' => false]);
            }
            $dx->fill([
                'diagnosis_text' => trim($d['diagnosis_text']),
                'icd_code' => ($d['icd_code'] ?? null) ? strtoupper(trim($d['icd_code'])) : null,
                'is_primary' => $primary,
            ])->save();
            $this->audit->log($actor->id, $actor->role, 'DIAGNOSIS_UPDATED', "diagnosis_id={$dx->id}");

            return $dx;
        });
    }

    public function remove(Diagnosis $diagnosis, Doctor $doctor, User $actor): void
    {
        DB::transaction(function () use ($diagnosis, $doctor, $actor) {
            $appt = Appointment::query()->whereKey($diagnosis->appointment_id)->lockForUpdate()->firstOrFail();
            $this->assertOwnsAndEditable($appt, $doctor);
            if ((int) $diagnosis->doctor_id !== (int) $doctor->id) {
                throw new ClinicalException('Only the doctor who recorded a diagnosis can remove it.', ClinicalException::FORBIDDEN);
            }
            $diagnosis->delete();
            $this->audit->log($actor->id, $actor->role, 'DIAGNOSIS_REMOVED', "diagnosis_id={$diagnosis->id} appointment_id={$appt->id}");
        });
    }

    private function assertOwnsAndEditable(Appointment $a, Doctor $doctor): void
    {
        if ((int) $a->doctor_id !== (int) $doctor->id) {
            throw new ClinicalException('This is not your appointment.', ClinicalException::FORBIDDEN);
        }
        if (! ClinicalRules::editable($a)) {
            throw new ClinicalException('Diagnoses can only be changed while the patient is checked in or in consultation.');
        }
    }
}
