<?php

namespace Tests\Feature\ClinicalRecords;

use App\Exceptions\ClinicalIntegrityException;
use App\Models\ConsultationNote;
use App\Models\ConsultationNoteAddendum;
use App\Models\AppointmentStatusHistory;
use App\Models\DoctorNoteTemplate;
use App\Models\OpdQueueEntry;
use App\Models\Prescription;
use App\Services\Appointments\BookingService;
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

    // ---------------------------------------------------------------------------------------------
    // Unified consultation workflow: list buttons by visit type, ONE common page, ONE final action (MARK AS COMPLETE)
    // ---------------------------------------------------------------------------------------------

    private function visitAs(string $mode, string $status = 'IN_CONSULTATION'): array
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit($status);
        $appt->forceFill(['consultation_mode' => $mode])->save();

        return [$clinic, $doctor, $patient, $appt->refresh()];
    }

    private function readyToComplete($doctor, $clinic, $appt): void
    {
        $this->asDoctor($doctor, $clinic)->post(route('doctor.diagnoses.store', $appt), ['diagnosis_text' => 'Viral URTI'])->assertSessionHas('status');
    }

    public function test_doctor_list_online_shows_join_video_call_and_consult_and_in_person_only_consult(): void
    {
        [$clinic, $doctor, $patient, $online] = $this->visitAs('ONLINE', 'CONFIRMED');
        $inPerson = Fixtures::appointment($patient, $doctor, $clinic, '2030-01-15', '11:00:00', 'CONFIRMED');
        $html = $this->asDoctor($doctor, $clinic)->get(route('doctor.appointments.index'))->assertOk()->getContent();
        $this->assertStringContainsString(route('video.room', $online), $html);
        $this->assertStringContainsString('Join Video Call', $html);
        $this->assertStringContainsString(route('doctor.consultation.show', $online), $html);
        $this->assertStringNotContainsString(route('video.room', $inPerson), $html);
        $this->assertStringContainsString(route('doctor.consultation.show', $inPerson), $html);
        $this->assertSame(1, substr_count($html, 'Join Video Call'));
        $this->assertStringNotContainsString('/status"', $html, 'no competing status/completion buttons in the list');
        $this->assertStringNotContainsString('Completed</button>', $html);
    }

    public function test_online_and_in_person_open_the_same_consultation_page_with_one_final_button(): void
    {
        foreach (['ONLINE' => 'Online', 'IN_PERSON' => 'In-person'] as $mode => $label) {
            [$clinic, $doctor, , $appt] = $this->visitAs($mode);
            $res = $this->asDoctor($doctor, $clinic)->get(route('doctor.consultation.show', $appt))->assertOk()->assertViewIs('doctor.consultation.show');
            $html = $res->getContent();
            $this->assertSame(1, substr_count($html, 'MARK AS COMPLETE</button>'), "$mode: exactly one final button");
            $this->assertStringContainsString('data-testid="visit-type"', $html);
            $this->assertMatchesRegularExpression('/data-testid="visit-type"[^>]*>.*?'.$label.'/s', $html);
            foreach (['Mark completed', 'Finalize &amp; issue prescription', 'Complete consultation', 'Finish visit', 'Complete appointment'] as $competing) {
                $this->assertStringNotContainsString($competing, $html);
            }
        }
    }

    public function test_the_consultation_page_works_without_a_video_call_and_has_no_final_button_once_completed(): void
    {
        [$clinic, $doctor, , $appt] = $this->visitAs('ONLINE', 'CONFIRMED');
        $this->assertNull($appt->videoSession);
        $html = $this->asDoctor($doctor, $clinic)->get(route('doctor.consultation.show', $appt))->assertOk()->getContent();
        $this->assertStringNotContainsString('MARK AS COMPLETE', $html, 'not editable before check-in');
        $appt->forceFill(['status' => 'COMPLETED'])->save();
        $this->asDoctor($doctor, $clinic)->get(route('doctor.consultation.show', $appt))->assertOk()->assertDontSee('MARK AS COMPLETE');
    }

    public function test_mark_as_complete_saves_note_finalizes_prescription_completes_appointment_and_queue(): void
    {
        [$clinic, $doctor, $patient, $appt] = $this->visitAs('ONLINE', 'CONFIRMED');
        $svc = $this->app->make(BookingService::class);
        $user = \App\Models\User::findOrFail($doctor->user_id);
        $svc->changeStatus($appt, 'CHECKED_IN', $user);            // creates the OPD queue entry
        $this->assertSame(1, OpdQueueEntry::where('appointment_id', $appt->id)->count());
        $this->readyToComplete($doctor, $clinic, $appt);
        $rx = ClinicalFixtures::draft($appt->refresh(), $doctor, ['Paracetamol']);

        $this->asDoctor($doctor, $clinic)->put(route('doctor.consultation.complete', $appt), $this->text)
            ->assertRedirect(route('doctor.appointments.index'))->assertSessionHas('status', 'Consultation completed.');

        $this->assertSame('COMPLETED', $appt->refresh()->status);
        $this->assertSame('finalized', $rx->refresh()->status);
        $this->assertNotNull($rx->content_hash);
        $note = ConsultationNote::firstOrFail();
        $this->assertSame('Viral URTI', $note->assessment);
        $this->assertSame('Review in 1 week', $note->follow_up);
        $this->assertSame('Completed', OpdQueueEntry::where('appointment_id', $appt->id)->firstOrFail()->status);
        $this->assertSame(['CHECKED_IN->IN_CONSULTATION', 'IN_CONSULTATION->COMPLETED'], AppointmentStatusHistory::where('appointment_id', $appt->id)->where('from_status', '!=', 'CONFIRMED')->orderBy('id')->get()->map(fn ($h) => $h->from_status.'->'.$h->to_status)->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'CONSULTATION_COMPLETED']);
        // the patient's existing access to finalized prescriptions is unchanged
        $this->asPatient($patient)->get(route('prescriptions.show', $rx))->assertOk();
    }

    public function test_mark_as_complete_from_in_consultation_without_a_prescription(): void
    {
        [$clinic, $doctor, , $appt] = $this->visitAs('IN_PERSON');
        $this->readyToComplete($doctor, $clinic, $appt);
        $this->asDoctor($doctor, $clinic)->put(route('doctor.consultation.complete', $appt), ['chief_complaint' => 'Cough'])->assertRedirect(route('doctor.appointments.index'));
        $this->assertSame('COMPLETED', $appt->refresh()->status);
        $this->assertSame(0, Prescription::count());
    }

    public function test_diagnosis_and_note_are_optional_but_a_bad_prescription_draft_blocks_completion_and_changes_nothing(): void
    {
        [$clinic, $doctor, , $appt] = $this->visitAs('IN_PERSON');
        $rx = ClinicalFixtures::draft($appt, $doctor, []);      // draft with no medicines
        $this->asDoctor($doctor, $clinic)->put(route('doctor.consultation.complete', $appt), ['plan' => 'Only a plan'])->assertSessionHasErrors('complete');
        $this->assertStringContainsString('no medicines', session('errors')->get('complete')[0]);
        $this->assertSame('IN_CONSULTATION', $appt->refresh()->status);
        $this->assertSame(0, ConsultationNote::count(), 'nothing is half-saved');
        $this->asDoctor($doctor, $clinic)->from(route('doctor.consultation.show', $appt))->followingRedirects()
            ->put(route('doctor.consultation.complete', $appt), ['plan' => 'Only a plan'])
            ->assertSee('This visit cannot be completed yet')->assertSee('Only a plan');   // errors shown, input kept

        $rx->delete();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.consultation.complete', $appt), [])->assertSessionHas('status');   // no diagnosis, no note
        $this->assertSame('COMPLETED', $appt->refresh()->status);
    }

    public function test_empty_prescription_draft_and_unacknowledged_warnings_block_completion(): void
    {
        [$clinic, $doctor, , $appt] = $this->visitAs('ONLINE');
        $this->readyToComplete($doctor, $clinic, $appt);
        $rx = ClinicalFixtures::draft($appt, $doctor, []);
        $this->asDoctor($doctor, $clinic)->put(route('doctor.consultation.complete', $appt), $this->text)->assertSessionHasErrors('complete');
        $this->assertSame('IN_CONSULTATION', $appt->refresh()->status);

        $rx->delete();
        $a = ClinicalFixtures::medicine('Warfarin');
        $b = ClinicalFixtures::medicine('Aspirin');
        ClinicalFixtures::interaction($a, $b, 'severe');
        $rx = ClinicalFixtures::draft($appt, $doctor, [$a, $b]);
        $this->asDoctor($doctor, $clinic)->put(route('doctor.consultation.complete', $appt), $this->text)->assertSessionHasErrors('complete');
        $this->asDoctor($doctor, $clinic)->put(route('doctor.consultation.complete', $appt), $this->text + ['acknowledge' => 1, 'ack_reason' => 'short'])->assertSessionHasErrors('complete');
        $this->assertSame('IN_CONSULTATION', $appt->refresh()->status);
        $this->assertSame('draft', $rx->refresh()->status);

        $this->asDoctor($doctor, $clinic)->put(route('doctor.consultation.complete', $appt), $this->text + ['acknowledge' => 1, 'ack_reason' => 'Monitored INR, benefit outweighs risk'])->assertSessionHas('status');
        $this->assertSame('COMPLETED', $appt->refresh()->status);
        $this->assertSame('finalized', $rx->refresh()->status);
        $this->assertSame('Monitored INR, benefit outweighs risk', $rx->interaction_ack_reason);
    }

    public function test_a_completed_appointment_cannot_be_completed_twice_or_changed(): void
    {
        [$clinic, $doctor, , $appt] = $this->visitAs('IN_PERSON');
        $this->readyToComplete($doctor, $clinic, $appt);
        $this->asDoctor($doctor, $clinic)->put(route('doctor.consultation.complete', $appt), $this->text)->assertSessionHas('status');
        $before = AppointmentStatusHistory::where('appointment_id', $appt->id)->count();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.consultation.complete', $appt), ['chief_complaint' => 'Changed after the fact'])->assertSessionHas('error');
        $this->assertSame($before, AppointmentStatusHistory::where('appointment_id', $appt->id)->count());
        $this->assertSame('Fever for 3 days', ConsultationNote::firstOrFail()->chief_complaint);
    }

    public function test_only_the_appointments_own_doctor_can_complete_it(): void
    {
        [$clinic, $doctor, $patient, $appt] = $this->visitAs('IN_PERSON');
        $this->readyToComplete($doctor, $clinic, $appt);
        $rival = Fixtures::doctor($clinic);
        $this->asDoctor($rival, $clinic)->put(route('doctor.consultation.complete', $appt), $this->text)->assertForbidden();
        $this->asPatient($patient)->put(route('doctor.consultation.complete', $appt), $this->text)->assertForbidden();
        $this->assertSame('IN_CONSULTATION', $appt->refresh()->status);
        $this->assertSame(0, ConsultationNote::count());
    }

    public function test_a_confirmed_appointment_cannot_be_completed_directly(): void
    {
        [$clinic, $doctor, , $appt] = $this->visitAs('ONLINE', 'CONFIRMED');
        $this->asDoctor($doctor, $clinic)->put(route('doctor.consultation.complete', $appt), $this->text)->assertSessionHas('error');
        $this->assertSame('CONFIRMED', $appt->refresh()->status);
    }

    public function test_opening_consult_starts_the_visit_so_no_check_in_or_start_buttons_are_needed(): void
    {
        foreach (['CONFIRMED', 'CHECKED_IN'] as $from) {
            [$clinic, $doctor, $patient, $appt] = $this->visitAs('ONLINE', $from);
            $appt->forceFill(['appointment_date' => \App\Services\Appointments\ClinicTime::today()->toDateString()])->save();
            $html = $this->asDoctor($doctor, $clinic)->get(route('doctor.consultation.show', $appt))->assertOk()->getContent();
            $this->assertSame('IN_CONSULTATION', $appt->refresh()->status);
            $this->assertStringContainsString('MARK AS COMPLETE</button>', $html);
            $this->assertStringNotContainsString('Mark checked in', $html);
            $this->assertStringNotContainsString('Mark in consultation', $html);
            $this->asDoctor($doctor, $clinic)->get(route('doctor.consultation.show', $appt))->assertOk();   // reopening is harmless
            $this->readyToComplete($doctor, $clinic, $appt);
            $this->asDoctor($doctor, $clinic)->put(route('doctor.consultation.complete', $appt), $this->text)->assertSessionHas('status');
            $this->assertSame('COMPLETED', $appt->refresh()->status);
        }
    }

    public function test_a_future_appointment_is_not_started_by_opening_it_and_a_rival_doctor_cannot_start_it(): void
    {
        [$clinic, $doctor, , $appt] = $this->visitAs('IN_PERSON', 'CONFIRMED');     // 2030: future
        $this->asDoctor($doctor, $clinic)->get(route('doctor.consultation.show', $appt))->assertOk();
        $this->assertSame('CONFIRMED', $appt->refresh()->status);
        $appt->forceFill(['appointment_date' => \App\Services\Appointments\ClinicTime::today()->toDateString()])->save();
        $this->asDoctor(Fixtures::doctor($clinic), $clinic)->get(route('doctor.consultation.show', $appt))->assertForbidden();
        $this->assertSame('CONFIRMED', $appt->refresh()->status);
    }
}
