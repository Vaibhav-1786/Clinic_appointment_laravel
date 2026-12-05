<?php

namespace Tests\Support;

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DrugInteraction;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionItem;

/** Fictional clinical rows for Milestone 6 tests. */
class ClinicalFixtures
{
    /** @return array{0: Clinic, 1: Doctor, 2: Patient, 3: Appointment} */
    public static function visit(string $status = 'IN_CONSULTATION'): array
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $patient = Fixtures::patient();

        return [$clinic, $doctor, $patient, Fixtures::appointment($patient, $doctor, $clinic, '2030-01-15', '10:00:00', $status)];
    }

    public static function medicine(string $name, ?string $generic = null, ?string $tags = null): Medicine
    {
        return Medicine::create(['name' => $name, 'generic_name' => $generic ?? strtolower($name), 'allergen_tags' => $tags]);
    }

    public static function interaction(Medicine $a, Medicine $b, string $severity = 'severe', string $text = 'Demo interaction text.'): DrugInteraction
    {
        [$x, $y] = $a->id < $b->id ? [$a, $b] : [$b, $a];

        return DrugInteraction::create(['medicine_a_id' => $x->id, 'medicine_b_id' => $y->id, 'severity' => $severity, 'description' => $text, 'source' => 'test']);
    }

    /** A draft prescription with the given medicine names (free text unless a Medicine is passed). */
    public static function draft(Appointment $a, Doctor $d, array $items): Prescription
    {
        $rx = new Prescription(['appointment_id' => $a->id, 'doctor_id' => $d->id, 'patient_id' => $a->patient_id, 'clinic_id' => $a->clinic_id, 'prescription_date' => '2030-01-15']);
        $rx->status = Prescription::STATUS_DRAFT;
        $rx->family_member_id = $a->family_member_id;      // M6c: same attribution the service applies
        $rx->save();
        foreach ($items as $it) {
            $m = $it instanceof Medicine ? $it : null;
            PrescriptionItem::create(['prescription_id' => $rx->id, 'medicine_id' => $m?->id, 'medicine_name' => $m?->name ?? $it, 'dosage' => '1 tab', 'frequency' => '1-0-1', 'duration' => '5 days']);
        }

        return $rx->refresh();
    }
}
