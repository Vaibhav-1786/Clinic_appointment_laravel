<?php

namespace Tests\Feature\ClinicalRecords;

use App\Models\Vital;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\ClinicalFixtures;
use Tests\Support\Fixtures;
use Tests\TestCase;

class VitalsTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function good(array $over = []): array
    {
        return array_merge(['systolic' => 120, 'diastolic' => 80, 'pulse' => 72, 'temperature_f' => 98.6, 'spo2' => 98, 'weight_kg' => 70, 'height_cm' => 175], $over);
    }

    public function test_doctor_records_vitals_for_own_appointment_and_derives_blood_pressure_text(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.vitals.store', $appt), $this->good())->assertRedirect()->assertSessionHas('status');

        $v = Vital::firstOrFail();
        $this->assertSame($patient->id, $v->patient_id);
        $this->assertSame($appt->id, $v->appointment_id);
        $this->assertSame('120/80', $v->blood_pressure);
        $this->assertSame('doctor', $v->recorded_by_role);
        $this->assertSame($doctor->user_id, $v->recorded_by);
    }

    public function test_receptionist_can_record_vitals_before_check_in_but_not_for_a_completed_visit(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit('CONFIRMED');
        $rec = Fixtures::receptionist($clinic);
        $this->asReceptionist($rec)->post(route('receptionist.vitals.store', $appt), $this->good())->assertRedirect()->assertSessionHas('status');
        $this->assertSame(1, Vital::count());

        $appt->forceFill(['status' => 'COMPLETED'])->save();
        $this->asReceptionist($rec)->post(route('receptionist.vitals.store', $appt), $this->good())->assertSessionHas('error');
        $this->assertSame(1, Vital::count());
    }

    public function test_impossible_and_inconsistent_values_are_rejected_server_side(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $url = route('doctor.vitals.store', $appt);
        foreach ([['systolic' => 400], ['pulse' => 5], ['spo2' => 101], ['temperature_f' => 20], ['weight_kg' => -3], ['pulse' => 'abc']] as $bad) {
            $this->asDoctor($doctor, $clinic)->post($url, $this->good($bad))->assertSessionHasErrors(array_key_first($bad));
        }
        // diastolic >= systolic, half a blood pressure, and an empty form are business-rule failures
        $this->asDoctor($doctor, $clinic)->post($url, $this->good(['systolic' => 80, 'diastolic' => 90]))->assertSessionHas('error');
        $this->asDoctor($doctor, $clinic)->post($url, ['systolic' => 120])->assertSessionHas('error');
        $this->asDoctor($doctor, $clinic)->post($url, [])->assertSessionHas('error');
        $this->assertSame(0, Vital::count());
    }

    public function test_patient_id_and_ownership_fields_in_the_request_are_ignored(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $other = Fixtures::patient();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.vitals.store', $appt), $this->good(['patient_id' => $other->id, 'recorded_by' => 999, 'recorded_by_role' => 'admin', 'appointment_id' => 12345]));
        $v = Vital::firstOrFail();
        $this->assertSame($patient->id, $v->patient_id);
        $this->assertSame('doctor', $v->recorded_by_role);
        $this->assertSame($appt->id, $v->appointment_id);
    }

    public function test_patient_can_log_own_home_reading_and_it_is_marked_self_reported(): void
    {
        $p = Fixtures::patient();
        $this->asPatient($p)->post(route('patient.records.vitals'), $this->good(['patient_id' => 999]))->assertSessionHas('status');
        $v = Vital::firstOrFail();
        $this->assertSame($p->id, $v->patient_id);
        $this->assertNull($v->appointment_id);
        $this->assertSame('patient', $v->recorded_by_role);
        $this->asPatient($p)->get(route('patient.records.index'))->assertOk()->assertSee('self-reported');
    }

    public function test_flags_and_bmi_are_informational_and_computed(): void
    {
        $v = new Vital(['systolic' => 160, 'diastolic' => 70, 'pulse' => 120, 'spo2' => 90, 'weight_kg' => 81, 'height_cm' => 180]);
        $fields = array_column(\App\Services\Clinical\VitalsService::flags($v), 'level', 'field');
        $this->assertSame(['systolic' => 'high', 'pulse' => 'high', 'spo2' => 'low'], $fields);
        $this->assertSame(25.0, \App\Services\Clinical\VitalsService::bmi($v));
        $this->assertNull(\App\Services\Clinical\VitalsService::bmi(new Vital(['weight_kg' => 70])));
    }

    public function test_audit_log_has_ids_only_never_readings(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.vitals.store', $appt), $this->good(['systolic' => 133, 'diastolic' => 77]));
        $log = \App\Models\AuditLog::where('action', 'VITALS_RECORDED')->firstOrFail();
        $this->assertStringNotContainsString('133', $log->description);
        $this->assertStringContainsString('patient_id=', $log->description);
    }
}
