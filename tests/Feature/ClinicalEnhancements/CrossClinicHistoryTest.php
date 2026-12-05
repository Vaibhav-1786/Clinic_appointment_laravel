<?php

namespace Tests\Feature\ClinicalEnhancements;

use App\Models\Clinic;
use App\Models\ConsultationNote;
use App\Models\CrossClinicAccessLog;
use App\Models\Diagnosis;
use App\Models\PatientConsent;
use App\Models\User;
use App\Services\PatientExtras\ConsentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\Support\M10Fixtures;
use Tests\TestCase;

/** Feature 2: consent-gated, audited, minimised cross-clinic history. */
class CrossClinicHistoryTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function world(): array
    {
        $w = M10Fixtures::world();                                   // clinic A, doctor A, patient, COMPLETED visit, finalized Rx
        $w['dx'] = new Diagnosis(['appointment_id' => $w['appt']->id, 'doctor_id' => $w['doctor']->id, 'patient_id' => $w['patient']->id, 'diagnosis_text' => 'Fictional hypertension', 'is_primary' => true]);
        $w['dx']->save();
        $note = new ConsultationNote(['appointment_id' => $w['appt']->id, 'doctor_id' => $w['doctor']->id, 'patient_id' => $w['patient']->id, 'chief_complaint' => 'SECRET-INTERNAL-NOTE']);
        $note->save();
        $w['clinicB'] = Fixtures::clinic();
        $w['doctorB'] = Fixtures::doctor($w['clinicB']);

        return $w;
    }

    private function grant(array $w, array $categories = ['diagnosis', 'prescription', 'appointment', 'vital'], ?string $expires = null): PatientConsent
    {
        return app(ConsentService::class)->grant($w['patient'], User::findOrFail($w['patient']->user_id), [
            'purpose' => 'medical_record_sharing', 'categories' => $categories, 'recipient_doctor_id' => $w['doctorB']->id, 'expires_at' => $expires]);
    }

    public function test_authorized_doctor_sees_only_granted_categories_with_source_clinic_and_record_date_and_the_access_is_logged(): void
    {
        $w = $this->world();
        $c = $this->grant($w, ['diagnosis', 'prescription']);
        $r = $this->asDoctor($w['doctorB'], $w['clinicB'])->get(route('doctor.cross-clinic.show', $c))->assertOk();
        $r->assertSee('Fictional hypertension')->assertSee($w['clinic']->name)->assertSee('2030-01-15');
        $r->assertDontSee('SECRET-INTERNAL-NOTE')->assertDontSee('Visits');           // appointment category was not granted
        $log = CrossClinicAccessLog::where('outcome', 'granted')->where('category', 'diagnosis')->firstOrFail();
        $this->assertSame($w['doctorB']->user_id, $log->viewer_user_id);
        $this->assertSame($w['clinicB']->id, $log->viewer_clinic_id);
        $this->assertSame($w['clinic']->id, $log->source_clinic_id);
        $this->assertSame($w['patient']->id, $log->patient_id);
    }

    public function test_consultation_notes_and_allergies_are_never_disclosed_even_with_every_category_granted(): void
    {
        $w = $this->world();
        $w['patient']->forceFill(['allergies' => 'FICTIONAL-ALLERGY'])->save();
        $c = $this->grant($w);
        $this->asDoctor($w['doctorB'], $w['clinicB'])->get(route('doctor.cross-clinic.show', $c))->assertOk()->assertDontSee('SECRET-INTERNAL-NOTE')->assertDontSee('FICTIONAL-ALLERGY');
    }

    public function test_a_doctor_who_is_not_the_recipient_is_refused_and_the_refusal_is_logged(): void
    {
        $w = $this->world();
        $c = $this->grant($w);
        $stranger = Fixtures::doctor($w['clinicB']);
        $this->asDoctor($stranger, $w['clinicB'])->get(route('doctor.cross-clinic.show', $c))->assertForbidden();
        $this->assertSame('not_recipient', CrossClinicAccessLog::where('outcome', 'denied')->value('reason'));
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('doctor.cross-clinic.show', $c))->assertForbidden();   // even the treating doctor is not the recipient
    }

    public function test_patients_receptionists_and_admins_cannot_open_shared_history(): void
    {
        $w = $this->world();
        $c = $this->grant($w);
        $this->asPatient($w['patient'])->get(route('doctor.cross-clinic.show', $c))->assertForbidden();
        $rec = Fixtures::receptionist($w['clinicB']);
        $this->asReceptionist($rec)->get(route('doctor.cross-clinic.show', $c))->assertForbidden();
        $this->freshRequest(true);
        $this->actingAs(Fixtures::user('admin'))->get(route('doctor.cross-clinic.show', $c))->assertForbidden();
    }

    public function test_withdrawn_consent_is_refused_immediately_and_logged_with_a_reason(): void
    {
        $w = $this->world();
        $c = $this->grant($w);
        $this->asDoctor($w['doctorB'], $w['clinicB'])->get(route('doctor.cross-clinic.show', $c))->assertOk();
        app(ConsentService::class)->withdraw($c, User::findOrFail($w['patient']->user_id), 'Changed my mind');
        $this->asDoctor($w['doctorB'], $w['clinicB'])->get(route('doctor.cross-clinic.show', $c))->assertForbidden();
        $this->assertTrue(CrossClinicAccessLog::where('outcome', 'denied')->where('reason', 'consent_withdrawn')->exists());
        $this->assertSame(0, $this->asDoctor($w['doctorB'], $w['clinicB'])->get(route('doctor.cross-clinic.index'))->viewData('consents')->count());
    }

    public function test_expired_consent_is_refused(): void
    {
        $w = $this->world();
        $c = $this->grant($w, ['diagnosis'], now()->addDay()->toDateTimeString());
        $c->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->asDoctor($w['doctorB'], $w['clinicB'])->get(route('doctor.cross-clinic.show', $c))->assertForbidden();
        $this->assertTrue(CrossClinicAccessLog::where('outcome', 'denied')->where('reason', 'consent_expired')->exists());
    }

    public function test_a_clinic_that_does_not_participate_cannot_view_and_its_records_are_not_shared(): void
    {
        $w = $this->world();
        $c = $this->grant($w, ['diagnosis']);
        Clinic::whereKey($w['clinicB']->id)->update(['cross_clinic_sharing' => 0]);
        $this->asDoctor($w['doctorB'], $w['clinicB'])->get(route('doctor.cross-clinic.show', $c))->assertForbidden();
        $this->assertTrue(CrossClinicAccessLog::where('reason', 'clinic_not_participating')->exists());
        Clinic::whereKey($w['clinicB']->id)->update(['cross_clinic_sharing' => 1]);
        Clinic::whereKey($w['clinic']->id)->update(['cross_clinic_sharing' => 0]);      // SOURCE opts out
        $this->asDoctor($w['doctorB'], $w['clinicB'])->get(route('doctor.cross-clinic.show', $c))->assertOk()->assertDontSee('Fictional hypertension');
    }

    public function test_only_the_account_holders_own_records_are_shared_never_a_family_members(): void
    {
        $w = $this->world();
        $m = Fixtures::familyMember($w['patient']);
        $a2 = Fixtures::appointment($w['patient'], $w['doctor'], $w['clinic'], '2030-02-01', '10:00:00', 'COMPLETED');
        $a2->forceFill(['family_member_id' => $m->id])->save();
        (new Diagnosis(['appointment_id' => $a2->id, 'doctor_id' => $w['doctor']->id, 'patient_id' => $w['patient']->id, 'diagnosis_text' => 'RELATIVE-DIAGNOSIS']))->forceFill(['family_member_id' => $m->id])->save();
        $c = $this->grant($w, ['diagnosis']);
        $this->asDoctor($w['doctorB'], $w['clinicB'])->get(route('doctor.cross-clinic.show', $c))->assertOk()->assertSee('Fictional hypertension')->assertDontSee('RELATIVE-DIAGNOSIS');
    }

    public function test_the_patient_sees_who_viewed_their_records_and_only_their_own_log(): void
    {
        $w = $this->world();
        $c = $this->grant($w, ['diagnosis']);
        $this->asDoctor($w['doctorB'], $w['clinicB'])->get(route('doctor.cross-clinic.show', $c))->assertOk();
        $this->asPatient($w['patient'])->get(route('patient.record-access'))->assertOk()->assertSee($w['doctorB']->full_name)->assertSee($w['clinicB']->name);
        $other = Fixtures::patient();
        $this->asPatient($other)->get(route('patient.record-access'))->assertOk()->assertDontSee($w['doctorB']->full_name);
    }

    public function test_the_access_log_is_append_only(): void
    {
        $w = $this->world();
        $c = $this->grant($w, ['diagnosis']);
        $this->asDoctor($w['doctorB'], $w['clinicB'])->get(route('doctor.cross-clinic.show', $c));
        $row = CrossClinicAccessLog::firstOrFail();
        $this->expectException(\App\Exceptions\ClinicalIntegrityException::class);
        $row->delete();
    }
}
