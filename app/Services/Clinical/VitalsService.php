<?php

namespace App\Services\Clinical;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use App\Models\Vital;
use App\Services\Appointments\ClinicTime;
use App\Services\AuditLogger;

/**
 * Vitals are append-only measurements: a wrong reading is corrected by recording a new one (the history stays honest).
 * Hard validation limits (in the FormRequest) reject impossible values; the "flags" below are informational
 * general-adult reference ranges for the UI and are NOT a diagnosis.
 */
class VitalsService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string,mixed> $d validated input */
    public function record(Patient $patient, ?Appointment $appointment, User $actor, array $d, ?int $familyMemberId = null): Vital
    {
        if ($appointment && (int) $appointment->patient_id !== (int) $patient->id) {
            throw new ClinicalException('That appointment does not belong to this patient.', ClinicalException::FORBIDDEN);
        }
        if ($appointment && $actor->role !== User::ROLE_PATIENT && ! ClinicalRules::vitalsOpen($appointment)) {
            throw new ClinicalException('Vitals can only be recorded for a confirmed, checked-in or in-consultation appointment.');
        }

        // M6c: the subject is the appointment's family member; for a self-recorded reading it is the (owned) member chosen, else the account holder.
        $subjectId = $appointment ? $appointment->family_member_id : $familyMemberId;
        if (! $appointment && $subjectId !== null && ! \App\Models\FamilyMember::query()->where('id', $subjectId)->where('patient_id', $patient->id)->exists()) {
            throw new ClinicalException('That family member does not belong to this account.', ClinicalException::FORBIDDEN);
        }

        $sys = $d['systolic'] ?? null;
        $dia = $d['diastolic'] ?? null;
        if (($sys === null) !== ($dia === null)) {
            throw new ClinicalException('Enter both systolic and diastolic blood pressure, or neither.');
        }
        if ($sys !== null && (int) $sys <= (int) $dia) {
            throw new ClinicalException('Systolic pressure must be higher than diastolic pressure.');
        }
        $measured = ['systolic', 'pulse', 'temperature_f', 'spo2', 'weight_kg', 'height_cm', 'blood_sugar', 'respiratory_rate'];
        if (collect($measured)->every(fn ($k) => ($d[$k] ?? null) === null || $d[$k] === '')) {
            throw new ClinicalException('Enter at least one measurement.');
        }

        $v = new Vital([
            'patient_id' => $patient->id,
            'appointment_id' => $appointment?->id,
            'recorded_by' => $actor->id,
            'recorded_by_role' => $actor->role,
            'systolic' => $sys, 'diastolic' => $dia,
            'blood_pressure' => $sys !== null ? "{$sys}/{$dia}" : null,
            'pulse' => $d['pulse'] ?? null, 'temperature_f' => $d['temperature_f'] ?? null, 'spo2' => $d['spo2'] ?? null,
            'weight_kg' => $d['weight_kg'] ?? null, 'height_cm' => $d['height_cm'] ?? null, 'blood_sugar' => $d['blood_sugar'] ?? null,
            'respiratory_rate' => $d['respiratory_rate'] ?? null,
            'notes' => isset($d['notes']) && $d['notes'] !== '' ? $d['notes'] : null,
            'recorded_at' => now(),
        ]);
        $v->family_member_id = $subjectId;
        $v->save();

        $this->audit->log($actor->id, $actor->role, 'VITALS_RECORDED', "vital_id={$v->id} patient_id={$patient->id}");   // ids only

        return $v;
    }

    /**
     * Informational flags against general adult ranges. Returns list of [field, label, level] where level is 'high'|'low'.
     *
     * @return list<array{field:string,label:string,level:string}>
     */
    public static function flags(Vital $v): array
    {
        $f = [];
        $chk = function (string $field, string $label, ?float $val, ?float $lo, ?float $hi) use (&$f) {
            if ($val === null) {
                return;
            }
            if ($hi !== null && $val > $hi) {
                $f[] = ['field' => $field, 'label' => $label, 'level' => 'high'];
            } elseif ($lo !== null && $val < $lo) {
                $f[] = ['field' => $field, 'label' => $label, 'level' => 'low'];
            }
        };
        $chk('systolic', 'Systolic BP', $v->systolic, 90, 139);
        $chk('diastolic', 'Diastolic BP', $v->diastolic, 60, 89);
        $chk('pulse', 'Pulse', $v->pulse, 50, 100);
        $chk('temperature_f', 'Temperature', $v->temperature_f !== null ? (float) $v->temperature_f : null, 96.0, 100.4);
        $chk('spo2', 'SpO₂', $v->spo2, 94, null);
        $chk('respiratory_rate', 'Respiratory rate', $v->respiratory_rate, 12, 20);

        return $f;
    }

    public static function bmi(Vital $v): ?float
    {
        if (! $v->weight_kg || ! $v->height_cm || (float) $v->height_cm <= 0) {
            return null;
        }
        $m = (float) $v->height_cm / 100;

        return round((float) $v->weight_kg / ($m * $m), 1);
    }

    public static function today(): string
    {
        return ClinicTime::today()->toDateString();
    }
}
