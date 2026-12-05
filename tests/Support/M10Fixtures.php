<?php

namespace Tests\Support;

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\InsuranceProfile;
use App\Models\Patient;
use App\Models\PrescriptionItem;
use App\Services\Clinical\PrescriptionService;

/** Fictional data for Milestone 10 tests. */
class M10Fixtures
{
    /** @return array{clinic:Clinic,doctor:Doctor,patient:Patient,appt:Appointment,item:PrescriptionItem,rx:\App\Models\Prescription} */
    public static function world(?Patient $patient = null, ?Clinic $clinic = null, ?Doctor $doctor = null, ?int $familyMemberId = null, string $time = '10:00:00'): array
    {
        $clinic ??= Fixtures::clinic();
        $doctor ??= Fixtures::doctor($clinic);
        $patient ??= Fixtures::patient();
        $appt = Fixtures::appointment($patient, $doctor, $clinic, '2030-01-15', $time, 'COMPLETED');
        if ($familyMemberId) {
            $appt->forceFill(['family_member_id' => $familyMemberId])->save();
        }
        $rx = ClinicalFixtures::draft($appt, $doctor, ['Amoxicillin '.Fixtures::next()]);
        $rx = app(PrescriptionService::class)->finalize($rx, $doctor, $doctor->user);

        return ['clinic' => $clinic, 'doctor' => $doctor, 'patient' => $patient, 'appt' => $appt, 'rx' => $rx, 'item' => $rx->prescriptionItems()->first()];
    }

    public static function insurance(Patient $patient, ?int $familyMemberId = null): InsuranceProfile
    {
        $p = new InsuranceProfile(['provider' => 'Fictional Insurer', 'policy_number' => 'POL-'.Fixtures::next().'999', 'policy_type' => 'Individual']);
        $p->patient_id = $patient->id;
        if ($familyMemberId) {
            $p->family_member_id = $familyMemberId;
        }
        $p->save();

        return $p->refresh();
    }
}
