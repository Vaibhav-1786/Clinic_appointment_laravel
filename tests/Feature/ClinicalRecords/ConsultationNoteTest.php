<?php

namespace Tests\Feature\ClinicalRecords;

use App\Exceptions\ClinicalIntegrityException;
use App\Models\ConsultationNote;
use App\Models\ConsultationNoteAddendum;
use App\Models\DoctorNoteTemplate;
use App\Services\Clinical\ConsultationNoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\ClinicalFixtures;
use Tests\Support\Fixtures;
use Tests\TestCase;

class ConsultationNoteTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private array $text = ['chief_complaint' => 'Fever for 3 days', 'examination' => 'Throat congested', 'assessment' => 'Viral URTI', 'plan' => 'Fluids, rest', 'follow_up' => 'Review in 1 week'];

    public function test_draft_is_upserted_one_note_per_appointment_and_blank_fields_become_null(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), $this->text)->assertSessionHas('status');
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), ['chief_complaint' => 'Updated', 'plan' => '  '])->assertSessionHas('status');
        $this->assertSame(1, ConsultationNote::count());
        $n = ConsultationNote::firstOrFail();
        $this->assertSame('Updated', $n->chief_complaint);
        $this->assertNull($n->plan);
        $this->assertSame('draft', $n->status);
        $this->assertSame('typed', $n->source);
        $this->assertSame($patient->id, $n->patient_id);
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), ['chief_complaint' => str_repeat('a', 5001)])->assertSessionHasErrors('chief_complaint');
    }

    public function test_source_cannot_be_forged_as_voice_and_ownership_comes_from_the_appointment(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $other = Fixtures::patient();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), $this->text + ['source' => 'voice', 'status' => 'signed', 'patient_id' => $other->id, 'doctor_id' => 777]);
        $n = ConsultationNote::firstOrFail();
        $this->assertSame('typed', $n->source);
        $this->assertSame('draft', $n->status);
        $this->assertSame($patient->id, $n->patient_id);
        $this->assertSame($doctor->id, $n->doctor_id);
    }

    public function test_sign_requires_content_then_locks_the_note_and_stores_a_verifiable_hash(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), ['plan' => 'Only a plan']);
        $note = ConsultationNote::firstOrFail();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.notes.sign', $note))->assertSessionHas('error');   // needs complaint or assessment
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), $this->text);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.notes.sign', $note))->assertSessionHas('status');

        $note->refresh();
        $svc = $this->app->make(ConsultationNoteService::class);
        $this->assertSame('signed', $note->status);
        $this->assertNotNull($note->signed_at);
        $this->assertSame('ok', $svc->verifyIntegrity($note));

        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), ['chief_complaint' => 'Edit after signing'])->assertSessionHas('error');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.notes.sign', $note))->assertSessionHas('error');
        $this->assertSame('Fever for 3 days', $note->fresh()->chief_complaint);
        $this->expectException(ClinicalIntegrityException::class);
        $note->fresh()->forceFill(['assessment' => 'tampered'])->save();
    }

    public function test_signed_note_cannot_be_deleted_and_direct_sql_tampering_is_detected(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), $this->text);
        $note = ConsultationNote::firstOrFail();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.notes.sign', $note));
        $svc = $this->app->make(ConsultationNoteService::class);
        try {
            $note->fresh()->delete();
            $this->fail('delete should be refused');
        } catch (ClinicalIntegrityException) {
            $this->addToAssertionCount(1);
        }
        \DB::table('consultation_notes')->where('id', $note->id)->update(['assessment' => 'Rewritten history']);
        $this->assertSame('tampered', $svc->verifyIntegrity($note->fresh()));
        $this->asDoctor($doctor, $clinic)->get(route('doctor.consultation.show', $appt))->assertOk()->assertSee('Integrity check FAILED');
    }

    public function test_addenda_are_append_only_and_only_for_signed_notes_by_the_author(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), $this->text);
        $note = ConsultationNote::firstOrFail();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.notes.addenda', $note), ['body' => 'too early'])->assertSessionHas('error');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.notes.sign', $note));
        $this->asDoctor($doctor, $clinic)->post(route('doctor.notes.addenda', $note), ['body' => ''])->assertSessionHasErrors('body');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.notes.addenda', $note), ['body' => 'Lab result received: normal.'])->assertSessionHas('status');
        $ad = ConsultationNoteAddendum::firstOrFail();
        foreach ([fn () => $ad->forceFill(['body' => 'x'])->save(), fn () => $ad->delete()] as $try) {
            try {
                $try();
                $this->fail('addenda must be append-only');
            } catch (ClinicalIntegrityException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->asDoctor(Fixtures::doctor($clinic), $clinic)->post(route('doctor.notes.addenda', $note), ['body' => 'intruder'])->assertForbidden();
        $this->assertSame(1, ConsultationNoteAddendum::count());
        $this->assertSame('ok', $this->app->make(ConsultationNoteService::class)->verifyIntegrity($note->fresh()), 'addenda do not change the signed hash');
    }

    public function test_templates_are_private_to_the_doctor_and_prefill_the_form(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.templates.store'), ['title' => 'Fever visit', 'chief_complaint' => 'Fever', 'plan' => 'Fluids', 'doctor_id' => 999])->assertSessionHas('status');
        $t = DoctorNoteTemplate::firstOrFail();
        $this->assertSame($doctor->id, $t->doctor_id, 'owner is never taken from input');
        $this->asDoctor($doctor, $clinic)->get(route('doctor.consultation.show', [$appt, 'template' => $t->id]))->assertOk()->assertSee('Fluids');

        $rival = Fixtures::doctor($clinic);
        $rivalAppt = Fixtures::appointment(Fixtures::patient(), $rival, $clinic, '2030-01-15', '11:00:00', 'IN_CONSULTATION');
        $this->asDoctor($rival, $clinic)->get(route('doctor.consultation.show', [$rivalAppt, 'template' => $t->id]))->assertOk()->assertDontSee('Fluids');
        $this->asDoctor($rival, $clinic)->delete(route('doctor.templates.destroy', $t))->assertForbidden();
        $this->asDoctor($rival, $clinic)->put(route('doctor.notes.save', $rivalAppt), ['chief_complaint' => 'x', 'template_id' => $t->id])->assertSessionHas('error');   // cannot attach someone else's template
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), ['chief_complaint' => 'Fever', 'template_id' => $t->id]);
        $this->assertSame('template', ConsultationNote::firstOrFail()->source);
        $this->asDoctor($doctor, $clinic)->delete(route('doctor.templates.destroy', $t))->assertSessionHas('status');
        $this->assertNull(ConsultationNote::firstOrFail()->fresh()->template_id, 'FK is ON DELETE SET NULL');
    }

    public function test_editing_is_closed_outside_checked_in_or_in_consultation(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit('CONFIRMED');
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), $this->text)->assertSessionHas('error');
        $this->assertSame(0, ConsultationNote::count());
        $this->asDoctor($doctor, $clinic)->get(route('doctor.consultation.show', $appt))->assertOk()->assertSee('not been checked in');
    }
}
