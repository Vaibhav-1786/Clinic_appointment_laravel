<?php

namespace Tests\Feature\ClinicalRecords;

use App\Models\Diagnosis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\ClinicalFixtures;
use Tests\Support\Fixtures;
use Tests\TestCase;

class DiagnosisTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    public function test_add_update_remove_with_single_primary(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.diagnoses.store', $appt), ['diagnosis_text' => 'Viral fever', 'icd_code' => 'b34.9'])->assertSessionHas('status');
        $first = Diagnosis::firstOrFail();
        $this->assertTrue($first->is_primary, 'the first diagnosis becomes primary');
        $this->assertSame('B34.9', $first->icd_code);
        $this->assertSame($patient->id, $first->patient_id);

        $this->asDoctor($doctor, $clinic)->post(route('doctor.diagnoses.store', $appt), ['diagnosis_text' => 'Dehydration', 'is_primary' => 1]);
        $this->assertSame(1, Diagnosis::where('is_primary', true)->count());
        $this->assertSame('Dehydration', Diagnosis::where('is_primary', true)->value('diagnosis_text'));

        $this->asDoctor($doctor, $clinic)->put(route('doctor.diagnoses.update', $first), ['diagnosis_text' => 'Viral fever (resolving)'])->assertSessionHas('status');
        $this->assertSame('Viral fever (resolving)', $first->fresh()->diagnosis_text);

        $this->asDoctor($doctor, $clinic)->delete(route('doctor.diagnoses.destroy', $first))->assertSessionHas('status');
        $this->assertSame(1, Diagnosis::count());
    }

    public function test_validation_and_closed_appointments(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.diagnoses.store', $appt), ['diagnosis_text' => ''])->assertSessionHasErrors('diagnosis_text');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.diagnoses.store', $appt), ['diagnosis_text' => 'x', 'icd_code' => '12<script>'])->assertSessionHasErrors();
        $appt->forceFill(['status' => 'COMPLETED'])->save();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.diagnoses.store', $appt), ['diagnosis_text' => 'Late entry'])->assertSessionHas('error');
        $this->assertSame(0, Diagnosis::count());
    }

    public function test_other_doctor_and_cross_clinic_access_is_denied(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $dx = Diagnosis::create(['appointment_id' => $appt->id, 'doctor_id' => $doctor->id, 'patient_id' => $patient->id, 'diagnosis_text' => 'Private']);
        $other = Fixtures::doctor($clinic);
        $this->asDoctor($other, $clinic)->post(route('doctor.diagnoses.store', $appt), ['diagnosis_text' => 'Injected'])->assertForbidden();
        $this->asDoctor($other, $clinic)->put(route('doctor.diagnoses.update', $dx), ['diagnosis_text' => 'Hijack'])->assertForbidden();
        $this->asDoctor($other, $clinic)->delete(route('doctor.diagnoses.destroy', $dx))->assertForbidden();
        // right doctor, but logged in to a different clinic
        $elsewhere = Fixtures::clinic();
        \App\Models\ClinicDoctor::create(['clinic_id' => $elsewhere->id, 'doctor_id' => $doctor->id]);   // valid membership, but not where this appointment is
        $this->asDoctor($doctor, $elsewhere)->post(route('doctor.diagnoses.store', $appt), ['diagnosis_text' => 'Wrong clinic'])->assertForbidden();
        $this->assertSame('Private', $dx->fresh()->diagnosis_text);
        $this->assertSame(1, Diagnosis::count());
    }
}
