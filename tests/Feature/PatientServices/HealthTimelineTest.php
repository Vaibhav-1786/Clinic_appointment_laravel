<?php

namespace Tests\Feature\PatientServices;

use App\Models\ConsultationNote;
use App\Models\Diagnosis;
use App\Models\Vital;
use App\Services\PatientExtras\HealthTimelineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\Support\M10Fixtures;
use Tests\TestCase;

class HealthTimelineTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function dx(array $w, string $text): Diagnosis
    {
        return Diagnosis::create(['appointment_id' => $w['appt']->id, 'doctor_id' => $w['doctor']->id, 'patient_id' => $w['patient']->id, 'diagnosis_text' => $text, 'is_primary' => 1]);
    }

    private function vital(array $w, ?int $apptId, string $bp, string $at = '2030-01-15 10:30:00'): Vital
    {
        return Vital::create(['patient_id' => $w['patient']->id, 'appointment_id' => $apptId, 'recorded_by' => $w['patient']->user_id, 'blood_pressure' => $bp, 'pulse' => 70, 'recorded_at' => $at, 'recorded_by_role' => 'patient']);
    }

    public function test_own_timeline_lists_authorised_records_newest_first(): void
    {
        $w = M10Fixtures::world();
        $this->dx($w, 'Fictional hypertension');
        $this->vital($w, $w['appt']->id, '130/85');
        $this->asPatient($w['patient'])->get(route('patient.timeline'))->assertOk()->assertSeeInOrder(['Vitals recorded at a visit', 'Appointment (completed)', 'Prescription issued', 'Diagnosis recorded'], false)->assertSee('Fictional hypertension')->assertSee('Amoxicillin');
    }

    public function test_family_member_records_never_mix_with_the_account_holders(): void
    {
        $patient = Fixtures::patient();
        $fm = Fixtures::familyMember($patient, ['full_name' => 'Relative Fiction']);
        $own = M10Fixtures::world($patient);
        $rel = M10Fixtures::world($patient, $own['clinic'], $own['doctor'], $fm->id, '11:00:00');
        $this->dx($own, 'OWN-DIAGNOSIS');
        $this->dx($rel, 'RELATIVE-DIAGNOSIS');

        $mine = $this->asPatient($patient)->get(route('patient.timeline'))->assertOk();
        $mine->assertSee('OWN-DIAGNOSIS')->assertDontSee('RELATIVE-DIAGNOSIS')->assertDontSee($rel['item']->medicine_name);
        $theirs = $this->asPatient($patient)->get(route('patient.timeline', ['member' => $fm->id]))->assertOk();
        $theirs->assertSee('RELATIVE-DIAGNOSIS')->assertDontSee('OWN-DIAGNOSIS')->assertDontSee($own['item']->medicine_name);
    }

    public function test_records_that_cannot_be_attributed_are_hidden_everywhere_and_counted(): void
    {
        $patient = Fixtures::patient();
        $fm = Fixtures::familyMember($patient);
        $w = M10Fixtures::world($patient);
        $this->vital($w, null, '999/99');                                              // typed in by the patient, no visit => ambiguous
        $this->asPatient($patient)->get(route('patient.timeline'))->assertOk()->assertDontSee('999/99')->assertSee('1 reading(s) you entered yourself are not shown');
        $this->asPatient($patient)->get(route('patient.timeline', ['member' => $fm->id]))->assertOk()->assertDontSee('999/99');
        $this->assertSame(1, app(HealthTimelineService::class)->unattributableCount($patient));
        $this->assertDatabaseHas('vitals', ['blood_pressure' => '999/99']);   // the original record is preserved
    }

    public function test_someone_elses_family_member_id_and_other_roles_are_refused(): void
    {
        $a = M10Fixtures::world();
        $b = Fixtures::patient();
        $theirs = Fixtures::familyMember($b);
        $this->asPatient($a['patient'])->get(route('patient.timeline', ['member' => $theirs->id]))->assertNotFound();
        $this->asDoctor($a['doctor'], $a['clinic'])->get(route('patient.timeline'))->assertForbidden();
        $this->asPatient(Fixtures::patient())->get(route('patient.timeline'))->assertOk()->assertSee('No records to show');
    }

    public function test_other_patients_records_never_appear(): void
    {
        $a = M10Fixtures::world();
        $b = M10Fixtures::world();
        $this->dx($b, 'STRANGER-DIAGNOSIS');
        $this->asPatient($a['patient'])->get(route('patient.timeline'))->assertOk()->assertDontSee('STRANGER-DIAGNOSIS')->assertDontSee($b['item']->medicine_name);
    }

    public function test_date_and_type_filters_and_pagination(): void
    {
        $w = M10Fixtures::world();
        $this->dx($w, 'FILTER-DX');
        $this->asPatient($w['patient'])->get(route('patient.timeline', ['types' => ['prescription']]))->assertOk()->assertSee('Prescription issued')->assertDontSee('FILTER-DX');
        $this->asPatient($w['patient'])->get(route('patient.timeline', ['from' => '2031-01-01', 'to' => '2031-12-31']))->assertOk()->assertSee('No records to show');
        $this->asPatient($w['patient'])->get(route('patient.timeline', ['from' => '2030-01-15', 'to' => '2030-01-15', 'types' => ['appointment']]))->assertOk()->assertSee('Appointment (completed)');

        for ($i = 0; $i < 20; $i++) {
            $this->vital($w, $w['appt']->id, '1'.$i.'0/80', '2030-01-15 1'.($i % 10).':00:00');
        }
        $svc = app(HealthTimelineService::class);
        $p1 = $svc->page($w['patient'], null, ['types' => ['vital']], 1, 15);
        $p2 = $svc->page($w['patient'], null, ['types' => ['vital']], 2, 15);
        $this->assertSame(20, $p1->total());
        $this->assertCount(15, $p1);
        $this->assertCount(5, $p2);
        $dates = collect($p1->items())->pluck('at')->all();
        $sorted = $dates;
        rsort($sorted);
        $this->assertSame($sorted, $dates, 'newest first');
    }

    public function test_consultation_notes_are_never_shown(): void
    {
        $w = M10Fixtures::world();
        if (class_exists(ConsultationNote::class)) {
            $note = new ConsultationNote();
            $this->assertNotContains('consultation', array_keys(HealthTimelineService::TYPES));
        }
        $this->asPatient($w['patient'])->get(route('patient.timeline'))->assertOk()->assertDontSee('SECRET-CLINICAL-NOTE')->assertSee('Consultation notes are not shown');
    }

}
