<?php

namespace Tests\Feature\ClinicalEnhancements;

use App\Models\ConsultationNote;
use App\Models\PatientVisibleNote;
use App\Models\PatientVisibleNoteEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\ClinicalFixtures;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Feature 5. */
class PatientVisibleNoteTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private const INTERNAL = 'INTERNAL-ONLY-ASSESSMENT-XYZ';

    private function setUpVisit(): array
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), ['assessment' => self::INTERNAL]);
        $this->asDoctor($doctor, $clinic)->put(route('doctor.patient-notes.save', $appt), ['title' => 'Your visit summary', 'body' => 'Drink fluids and rest.'])->assertSessionHas('status');

        return [$clinic, $doctor, $patient, $appt, PatientVisibleNote::firstOrFail()];
    }

    public function test_draft_is_invisible_to_the_patient_until_the_doctor_explicitly_approves(): void
    {
        [$clinic, $doctor, $patient, , $n] = $this->setUpVisit();
        $this->assertSame('draft', $n->status);
        $this->asPatient($patient)->get(route('patient.visit-notes.show', $n))->assertForbidden();
        $this->asPatient($patient)->get(route('patient.visit-notes.index'))->assertOk()->assertDontSee('Your visit summary');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.patient-notes.publish', $n))->assertSessionHas('error');     // no approval ticked
        $this->assertSame('draft', $n->refresh()->status);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.patient-notes.publish', $n), ['approve' => '1'])->assertSessionHas('status');
        $this->assertSame('published', $n->refresh()->status);
        $this->asPatient($patient)->get(route('patient.visit-notes.show', $n))->assertOk()->assertSee('Drink fluids and rest.');
    }

    public function test_internal_notes_never_leak_to_the_patient_in_any_status(): void
    {
        [$clinic, $doctor, $patient, , $n] = $this->setUpVisit();
        $this->assertSame(1, ConsultationNote::count());
        $this->asDoctor($doctor, $clinic)->post(route('doctor.patient-notes.publish', $n), ['approve' => '1']);
        foreach ([route('patient.visit-notes.index'), route('patient.visit-notes.show', $n), route('patient.records.index')] as $url) {
            $this->asPatient($patient)->get($url)->assertOk()->assertDontSee(self::INTERNAL);
        }
        $this->assertStringNotContainsString(self::INTERNAL, (string) $n->refresh()->body.$n->published_body);       // never copied across
        $this->assertNotSame(ConsultationNote::class, PatientVisibleNote::class);
    }

    public function test_edits_after_publication_do_not_reach_the_patient_until_republished_and_version_history_is_kept(): void
    {
        [$clinic, $doctor, $patient, $appt, $n] = $this->setUpVisit();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.patient-notes.publish', $n), ['approve' => '1']);
        $this->asDoctor($doctor, $clinic)->put(route('doctor.patient-notes.save', $appt), ['title' => 'Your visit summary', 'body' => 'UNAPPROVED NEW TEXT']);
        $this->assertTrue($n->refresh()->hasUnpublishedChanges());
        $this->asPatient($patient)->get(route('patient.visit-notes.show', $n))->assertSee('Drink fluids and rest.')->assertDontSee('UNAPPROVED NEW TEXT');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.patient-notes.publish', $n), ['approve' => '1'])->assertSessionHas('status');
        $this->assertSame(2, $n->refresh()->published_version);
        $this->asPatient($patient)->get(route('patient.visit-notes.show', $n))->assertSee('UNAPPROVED NEW TEXT');
        $this->assertSame(['created', 'published', 'edited', 'viewed', 'republished', 'viewed'], PatientVisibleNoteEvent::orderBy('id')->pluck('event')->all());
        $this->assertSame(64, strlen(PatientVisibleNoteEvent::where('event', 'republished')->value('content_hash')));
        $this->assertStringNotContainsString('UNAPPROVED', json_encode(PatientVisibleNoteEvent::all()));              // history stores hashes, not text
    }

    public function test_withdrawn_notes_disappear_from_the_patient_and_need_a_fresh_approval_to_return(): void
    {
        [$clinic, $doctor, $patient, , $n] = $this->setUpVisit();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.patient-notes.publish', $n), ['approve' => '1']);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.patient-notes.withdraw', $n), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.patient-notes.withdraw', $n), ['reason' => 'Contains an error'])->assertSessionHas('status');
        $this->assertSame('withdrawn', $n->refresh()->status);
        $this->asPatient($patient)->get(route('patient.visit-notes.show', $n))->assertForbidden();
        $this->asPatient($patient)->get(route('patient.visit-notes.index'))->assertDontSee('Your visit summary');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.patient-notes.withdraw', $n), ['reason' => 'Again again'])->assertSessionHas('error');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.patient-notes.publish', $n), ['approve' => '1'])->assertSessionHas('status');
        $this->assertSame(2, $n->refresh()->published_version);
    }

    public function test_other_patients_other_doctors_receptionists_and_admins_cannot_access(): void
    {
        [$clinic, $doctor, $patient, $appt, $n] = $this->setUpVisit();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.patient-notes.publish', $n), ['approve' => '1']);
        $this->asPatient(Fixtures::patient())->get(route('patient.visit-notes.show', $n))->assertForbidden();
        $this->asPatient(Fixtures::patient())->get(route('patient.visit-notes.index'))->assertDontSee('Your visit summary');
        $other = Fixtures::doctor($clinic);
        $this->asDoctor($other, $clinic)->post(route('doctor.patient-notes.withdraw', $n), ['reason' => 'Not my note'])->assertForbidden();
        $this->asDoctor($other, $clinic)->put(route('doctor.patient-notes.save', $appt), ['title' => 't', 'body' => 'b'])->assertForbidden();
        $this->asPatient($patient)->post(route('doctor.patient-notes.publish', $n), ['approve' => '1'])->assertForbidden();
        $this->asReceptionist(Fixtures::receptionist($clinic))->get(route('patient.visit-notes.show', $n))->assertForbidden();
        $this->freshRequest(true);
        $this->actingAs(Fixtures::user('admin'))->get(route('patient.visit-notes.show', $n))->assertForbidden();
        $this->assertSame('published', $n->refresh()->status);
    }

    public function test_family_member_notes_belong_to_the_managing_account_and_are_labelled_with_the_member(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $m = Fixtures::familyMember($patient, ['full_name' => 'Fictional Child']);
        $appt->forceFill(['family_member_id' => $m->id])->save();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.patient-notes.save', $appt), ['title' => 'Child visit', 'body' => 'Rest.']);
        $n = PatientVisibleNote::firstOrFail();
        $this->assertSame($m->id, $n->family_member_id);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.patient-notes.publish', $n), ['approve' => '1']);
        $this->asPatient($patient)->get(route('patient.visit-notes.index'))->assertSee('Fictional Child');
        $this->asPatient(Fixtures::patient())->get(route('patient.visit-notes.show', $n))->assertForbidden();
    }

    public function test_validation_and_state_rules(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit('CONFIRMED');
        $this->asDoctor($doctor, $clinic)->put(route('doctor.patient-notes.save', $appt), ['title' => '', 'body' => 'x'])->assertSessionHasErrors('title');
        $this->asDoctor($doctor, $clinic)->put(route('doctor.patient-notes.save', $appt), ['title' => 't', 'body' => str_repeat('a', 5001)])->assertSessionHasErrors('body');
        $this->asDoctor($doctor, $clinic)->put(route('doctor.patient-notes.save', $appt), ['title' => 't', 'body' => 'b'])->assertSessionHas('error');   // not yet checked in
        $this->assertSame(0, PatientVisibleNote::count());
    }

    public function test_html_in_a_note_is_escaped_for_the_patient(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.patient-notes.save', $appt), ['title' => 'T', 'body' => '<script>alert(1)</script>']);
        $n = PatientVisibleNote::firstOrFail();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.patient-notes.publish', $n), ['approve' => '1']);
        $this->asPatient($patient)->get(route('patient.visit-notes.show', $n))->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    }
}
