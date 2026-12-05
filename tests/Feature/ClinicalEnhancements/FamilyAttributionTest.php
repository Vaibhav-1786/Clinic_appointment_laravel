<?php

namespace Tests\Feature\ClinicalEnhancements;

use App\Models\AuditLog;
use App\Models\ConsultationNote;
use App\Models\Diagnosis;
use App\Models\Prescription;
use App\Models\Vital;
use App\Services\Clinical\PrescriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\ClinicalFixtures;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Feature 7 (HIGH RISK): one account, several people, strictly separated medical records. */
class FamilyAttributionTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    /** account holder + two relatives, one doctor, one visit each. */
    private function family(): array
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $patient = Fixtures::patient();
        $patient->forceFill(['allergies' => 'HOLDER-ALLERGY', 'blood_group' => 'O+'])->save();
        $child = Fixtures::familyMember($patient, ['full_name' => 'Fictional Child', 'allergies' => 'CHILD-ALLERGY']);
        $parent = Fixtures::familyMember($patient, ['full_name' => 'Fictional Parent', 'allergies' => 'PARENT-ALLERGY']);
        $visit = function ($member, string $time) use ($patient, $doctor, $clinic) {
            $a = Fixtures::appointment($patient, $doctor, $clinic, '2030-01-15', $time, 'IN_CONSULTATION');
            $a->forceFill(['family_member_id' => $member?->id])->save();

            return $a;
        };

        return compact('clinic', 'doctor', 'patient', 'child', 'parent') + ['aSelf' => $visit(null, '09:00:00'), 'aChild' => $visit($child, '10:00:00'), 'aParent' => $visit($parent, '11:00:00')];
    }

    private function recordEverything(array $f): void
    {
        foreach ([[$f['aSelf'], 'DX-HOLDER', 'RX-HOLDER'], [$f['aChild'], 'DX-CHILD', 'RX-CHILD'], [$f['aParent'], 'DX-PARENT', 'RX-PARENT']] as [$a, $dx, $rx]) {
            $this->asDoctor($f['doctor'], $f['clinic'])->post(route('doctor.diagnoses.store', $a), ['diagnosis_text' => $dx]);
            $this->asDoctor($f['doctor'], $f['clinic'])->post(route('doctor.vitals.store', $a), ['pulse' => 70 + $a->id]);
            $this->asDoctor($f['doctor'], $f['clinic'])->put(route('doctor.notes.save', $a), ['chief_complaint' => 'NOTE-'.$dx]);
            $d = ClinicalFixtures::draft($a, $f['doctor'], [$rx]);
            app(PrescriptionService::class)->finalize($d, $f['doctor'], $f['doctor']->user);
        }
    }

    public function test_every_clinical_record_is_attributed_to_the_person_who_received_care(): void
    {
        $f = $this->family();
        $this->recordEverything($f);
        foreach (['aSelf' => null, 'aChild' => $f['child']->id, 'aParent' => $f['parent']->id] as $key => $expected) {
            $a = $f[$key];
            $this->assertSame($expected, Diagnosis::where('appointment_id', $a->id)->value('family_member_id'), "diagnosis $key");
            $this->assertSame($expected, Vital::where('appointment_id', $a->id)->value('family_member_id'), "vital $key");
            $this->assertSame($expected, ConsultationNote::where('appointment_id', $a->id)->value('family_member_id'), "note $key");
            $this->assertSame($expected, Prescription::where('appointment_id', $a->id)->value('family_member_id'), "rx $key");
            $this->assertSame($f['patient']->id, Prescription::where('appointment_id', $a->id)->value('patient_id'));    // the account link is preserved
        }
    }

    public function test_patient_sees_strictly_separate_records_per_person_and_cannot_cross_over(): void
    {
        $f = $this->family();
        $this->recordEverything($f);
        $page = fn (?int $m) => $this->asPatient($f['patient'])->get(route('patient.records.index', $m ? ['member' => $m] : []))->assertOk()->getContent();
        $self = $page(null);
        $this->assertStringContainsString('DX-HOLDER', $self);
        $this->assertStringContainsString('HOLDER-ALLERGY', $self);
        foreach (['DX-CHILD', 'DX-PARENT', 'CHILD-ALLERGY', 'PARENT-ALLERGY'] as $leak) {
            $this->assertStringNotContainsString($leak, $self);
        }
        $child = $page($f['child']->id);
        $this->assertStringContainsString('DX-CHILD', $child);
        $this->assertStringContainsString('CHILD-ALLERGY', $child);
        foreach (['DX-HOLDER', 'DX-PARENT', 'HOLDER-ALLERGY', 'PARENT-ALLERGY'] as $leak) {
            $this->assertStringNotContainsString($leak, $child);
        }
    }

    public function test_another_accounts_family_member_cannot_be_viewed_or_written_through_the_member_parameter(): void
    {
        $f = $this->family();
        $stranger = Fixtures::patient();
        $theirs = Fixtures::familyMember($stranger);
        $this->asPatient($f['patient'])->get(route('patient.records.index', ['member' => $theirs->id]))->assertNotFound();
        $this->asPatient($f['patient'])->get(route('patient.records.index', ['member' => 'abc']))->assertNotFound();
        $this->asPatient($f['patient'])->post(route('patient.records.vitals', ['member' => $theirs->id]), ['pulse' => 80])->assertSessionHas('error');
        $this->assertSame(0, Vital::count());
        $this->asPatient($f['patient'])->post(route('patient.records.vitals', ['member' => $f['child']->id]), ['pulse' => 81]);
        $this->assertSame($f['child']->id, Vital::firstOrFail()->family_member_id);
    }

    public function test_the_consultation_screen_uses_the_relatives_allergies_age_and_last_reading_not_the_account_holders(): void
    {
        $f = $this->family();
        $this->recordEverything($f);
        $html = $this->asDoctor($f['doctor'], $f['clinic'])->get(route('doctor.consultation.show', $f['aChild']))->assertOk()->getContent();
        $this->assertStringContainsString('CHILD-ALLERGY', $html);
        $this->assertStringNotContainsString('HOLDER-ALLERGY', $html);
        $this->assertStringNotContainsString('PARENT-ALLERGY', $html);
        $this->assertStringContainsString('belong to Fictional Child', $html);
        $v = Vital::create(['patient_id' => $f['patient']->id, 'recorded_at' => now()->subDay(), 'pulse' => 999, 'recorded_by' => $f['patient']->user_id, 'recorded_by_role' => 'patient']);     // account holder's old reading
        $v->forceFill(['family_member_id' => null])->save();
        $this->assertStringNotContainsString('999', $this->asDoctor($f['doctor'], $f['clinic'])->get(route('doctor.consultation.show', $f['aChild']))->getContent());
    }

    public function test_allergy_screening_uses_the_person_receiving_the_prescription(): void
    {
        $f = $this->family();
        $f['child']->forceFill(['allergies' => 'fictolin'])->save();
        $childRx = ClinicalFixtures::draft($f['aChild'], $f['doctor'], ['Fictolin 250']);
        $holderRx = ClinicalFixtures::draft($f['aSelf'], $f['doctor'], ['Fictolin 250']);
        $checker = app(\App\Services\Clinical\Interactions\InteractionChecker::class);
        $this->assertCount(1, $checker->check($childRx)->allergyAlerts);
        $this->assertCount(0, $checker->check($holderRx)->allergyAlerts);          // the holder is not allergic
    }

    public function test_doctor_history_is_per_person_and_a_doctor_who_never_treated_a_relative_cannot_open_them(): void
    {
        $f = $this->family();
        $this->recordEverything($f);
        $h = fn ($m = null) => $this->asDoctor($f['doctor'], $f['clinic'])->get(route('doctor.patients.history', $m ? [$f['patient'], 'member' => $m->id] : [$f['patient']]));
        $h()->assertOk()->assertSee('DX-HOLDER')->assertDontSee('DX-CHILD')->assertDontSee('NOTE-DX-PARENT');
        $h($f['child'])->assertOk()->assertSee('DX-CHILD')->assertSee('CHILD-ALLERGY')->assertDontSee('DX-HOLDER')->assertDontSee('DX-PARENT');
        // a second doctor who only ever saw the child
        $d2 = Fixtures::doctor($f['clinic']);
        $a = Fixtures::appointment($f['patient'], $d2, $f['clinic'], '2030-01-16', '09:00:00', 'COMPLETED');
        $a->forceFill(['family_member_id' => $f['child']->id])->save();
        $r = $this->asDoctor($d2, $f['clinic'])->get(route('doctor.patients.history', $f['patient']));
        $r->assertRedirect(route('doctor.patients.history', [$f['patient'], 'member' => $f['child']->id]));
        $this->asDoctor($d2, $f['clinic'])->get(route('doctor.patients.history', [$f['patient'], 'member' => $f['parent']->id]))->assertForbidden();
        $this->asDoctor($d2, $f['clinic'])->get(route('doctor.patients.history', [$f['patient'], 'member' => 'x']))->assertForbidden();
    }

    public function test_prescription_documents_name_the_relative_and_remain_visible_to_the_account_holder_only(): void
    {
        $f = $this->family();
        $d = ClinicalFixtures::draft($f['aChild'], $f['doctor'], ['Fictomol']);
        $rx = app(PrescriptionService::class)->finalize($d, $f['doctor'], $f['doctor']->user);
        $this->asPatient($f['patient'])->get(route('prescriptions.show', $rx))->assertOk()->assertSee('Fictional Child')->assertSee('account holder');
        $this->asPatient(Fixtures::patient())->get(route('prescriptions.show', $rx))->assertForbidden();
    }

    public function test_receptionists_record_vitals_against_the_booked_person_and_history_is_preserved(): void
    {
        $f = $this->family();
        $f['aChild']->forceFill(['status' => 'CONFIRMED'])->save();
        $rec = Fixtures::receptionist($f['clinic']);
        $this->asReceptionist($rec)->post(route('doctor.vitals.store', $f['aChild']), ['pulse' => 88])->assertForbidden();   // wrong route group for the role
        $this->asReceptionist($rec)->post(route('receptionist.vitals.store', $f['aChild']), ['pulse' => 88]);
        $this->assertSame($f['child']->id, Vital::where('appointment_id', $f['aChild']->id)->value('family_member_id'));
    }
}
