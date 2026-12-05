<?php

namespace Tests\Feature\ClinicalEnhancements;

use App\Models\AuditLog;
use App\Models\ConsultationNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\ClinicalFixtures;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Feature 1 (server side). The browser part is covered by tests/js/dictation.test.mjs. */
class DictationTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    public function test_reviewed_dictated_text_is_saved_as_an_editable_draft_with_voice_provenance_and_is_never_signed(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), ['chief_complaint' => 'Dictated complaint', 'dictated' => '1'])->assertSessionHas('status');
        $n = ConsultationNote::firstOrFail();
        $this->assertSame('voice', $n->source);
        $this->assertSame('draft', $n->status);
        $this->assertNull($n->signed_at);
        $this->assertSame($patient->id, $n->patient_id);
        $this->assertSame($appt->id, $n->appointment_id);
        $this->assertSame(1, AuditLog::where('action', 'CONSULTATION_NOTE_DICTATED')->count());
        $this->assertStringNotContainsString('Dictated complaint', AuditLog::where('action', 'CONSULTATION_NOTE_DICTATED')->value('description'));   // text never in the audit trail
    }

    public function test_provenance_stays_voice_after_a_typed_edit_and_can_still_be_edited_until_signed(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), ['chief_complaint' => 'First', 'dictated' => '1']);
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), ['chief_complaint' => 'Edited by hand', 'dictated' => '0']);
        $n = ConsultationNote::firstOrFail();
        $this->assertSame('Edited by hand', $n->chief_complaint);
        $this->assertSame('voice', $n->source);
    }

    public function test_the_flag_must_be_boolean_and_audio_or_forged_source_is_ignored(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), ['chief_complaint' => 'x', 'dictated' => 'banana'])->assertSessionHasErrors('dictated');
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), ['chief_complaint' => 'x', 'source' => 'voice', 'audio' => 'RAWBYTES']);
        $this->assertSame('typed', ConsultationNote::firstOrFail()->source);
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('consultation_notes', 'audio_path'));   // no audio column exists
    }

    public function test_only_the_appointments_own_doctor_may_save_and_patients_and_other_doctors_are_refused(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $other = Fixtures::doctor($clinic);
        $this->asDoctor($other, $clinic)->put(route('doctor.notes.save', $appt), ['chief_complaint' => 'x', 'dictated' => '1'])->assertForbidden();
        $this->asPatient($patient)->put(route('doctor.notes.save', $appt), ['chief_complaint' => 'x', 'dictated' => '1'])->assertForbidden();
        $this->assertSame(0, ConsultationNote::count());
    }

    public function test_signed_notes_cannot_be_overwritten_by_dictation(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), ['chief_complaint' => 'Original', 'dictated' => '1']);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.notes.sign', ConsultationNote::firstOrFail()));
        $this->asDoctor($doctor, $clinic)->put(route('doctor.notes.save', $appt), ['chief_complaint' => 'Tampered', 'dictated' => '1'])->assertSessionHas('error');
        $this->assertSame('Original', ConsultationNote::firstOrFail()->chief_complaint);
    }

    public function test_the_page_discloses_data_handling_offers_every_control_and_keeps_manual_fields(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $html = $this->asDoctor($doctor, $clinic)->get(route('doctor.consultation.show', $appt))->assertOk()->getContent();
        $this->assertStringContainsString('data-testid="dictation-disclosure"', $html);
        $this->assertStringContainsString('does not receive, record or store any audio', $html);
        foreach (['data-dictation-start', 'data-dictation-pause', 'data-dictation-resume', 'data-dictation-stop', 'data-dictation-unsupported', 'aria-live="polite"'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringContainsString('<textarea', $html);                 // manual entry fallback
        $this->assertStringNotContainsString('type="file"', $html);            // no audio upload in this form
    }
}
