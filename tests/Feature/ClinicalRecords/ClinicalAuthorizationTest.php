<?php

namespace Tests\Feature\ClinicalRecords;

use App\Models\ConsultationNote;
use App\Models\Diagnosis;
use App\Models\Prescription;
use App\Models\User;
use App\Models\Vital;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\ClinicalFixtures;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Role matrix + IDOR + CSRF + mass-assignment for every clinical endpoint. */
class ClinicalAuthorizationTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function world(): array
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $rx = ClinicalFixtures::draft($appt, $doctor, ['Paracetamol']);
        $final = ClinicalFixtures::draft($appt, $doctor, ['Ibuprofen']);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.finalize', $final));
        $dx = Diagnosis::create(['appointment_id' => $appt->id, 'doctor_id' => $doctor->id, 'patient_id' => $patient->id, 'diagnosis_text' => 'Secret diagnosis']);
        $note = new ConsultationNote(['appointment_id' => $appt->id, 'doctor_id' => $doctor->id, 'patient_id' => $patient->id, 'chief_complaint' => 'Secret complaint']);
        $note->save();

        return compact('clinic', 'doctor', 'patient', 'appt', 'rx', 'final', 'dx', 'note');
    }

    public function test_guests_are_redirected_from_every_clinical_route(): void
    {
        $w = $this->world();
        $this->flushSession();
        foreach ([route('doctor.consultation.show', $w['appt']), route('patient.records.index'), route('prescriptions.show', $w['final']), route('prescriptions.print', $w['final']),
            route('doctor.patients.history', $w['patient']), route('doctor.medicines.search', ['q' => 'pa'])] as $url) {
            auth()->logout();
            $this->get($url)->assertRedirectContains('/login');
        }
    }

    public function test_patient_sees_only_own_finalized_prescriptions_diagnoses_and_never_drafts_or_notes(): void
    {
        $w = $this->world();
        $this->asPatient($w['patient'])->get(route('patient.records.index'))->assertOk()
            ->assertSee('Secret diagnosis')->assertSee('Prescription #'.$w['final']->id)
            ->assertDontSee('Prescription #'.$w['rx']->id)->assertDontSee('Secret complaint');
        $this->asPatient($w['patient'])->get(route('prescriptions.show', $w['final']))->assertOk();
        $this->asPatient($w['patient'])->get(route('prescriptions.show', $w['rx']))->assertForbidden();   // draft
        $this->asPatient($w['patient'])->get(route('doctor.consultation.show', $w['appt']))->assertForbidden();
        $this->asPatient($w['patient'])->get(route('doctor.patients.history', $w['patient']))->assertForbidden();
        $this->asPatient($w['patient'])->post(route('doctor.diagnoses.store', $w['appt']), ['diagnosis_text' => 'x'])->assertForbidden();
        $this->asPatient($w['patient'])->post(route('doctor.notes.sign', $w['note']))->assertForbidden();
        $this->asPatient($w['patient'])->post(route('doctor.prescriptions.cancel', $w['final']), ['reason' => 'patient cancels'])->assertForbidden();
    }

    public function test_another_patient_cannot_read_or_write_anything_of_this_patient_idor(): void
    {
        $w = $this->world();
        $eve = Fixtures::patient();
        $this->asPatient($eve)->get(route('prescriptions.show', $w['final']))->assertForbidden();
        $this->asPatient($eve)->get(route('prescriptions.print', $w['final']))->assertForbidden();
        $this->asPatient($eve)->get(route('patient.records.index'))->assertOk()->assertDontSee('Secret diagnosis')->assertDontSee('Ibuprofen');
        $this->asPatient($eve)->post(route('patient.records.vitals'), ['pulse' => 70, 'patient_id' => $w['patient']->id]);
        $this->assertSame(0, Vital::where('patient_id', $w['patient']->id)->count(), 'a posted patient_id must not redirect the reading');
        $this->assertSame(1, Vital::where('patient_id', $eve->id)->count());
        $this->asPatient($eve)->post(route('receptionist.vitals.store', $w['appt']), ['pulse' => 70])->assertForbidden();   // wrong role area
    }

    public function test_other_doctor_same_clinic_cannot_touch_the_visit_but_staff_of_another_clinic_fare_no_better(): void
    {
        $w = $this->world();
        $rival = Fixtures::doctor($w['clinic']);
        $this->asDoctor($rival, $w['clinic'])->get(route('doctor.consultation.show', $w['appt']))->assertForbidden();
        $this->asDoctor($rival, $w['clinic'])->get(route('prescriptions.show', $w['final']))->assertForbidden();
        $this->asDoctor($rival, $w['clinic'])->get(route('doctor.patients.history', $w['patient']))->assertForbidden();   // never treated them
        $this->asDoctor($rival, $w['clinic'])->post(route('doctor.vitals.store', $w['appt']), ['pulse' => 80])->assertForbidden();
        $this->asDoctor($rival, $w['clinic'])->post(route('doctor.prescriptions.items.store', $w['rx']), ['medicine_name' => 'Evil'])->assertForbidden();
        $this->asDoctor($rival, $w['clinic'])->post(route('doctor.prescriptions.finalize', $w['rx']))->assertForbidden();
        $this->asDoctor($rival, $w['clinic'])->post(route('doctor.prescriptions.cancel', $w['final']), ['reason' => 'sabotage'])->assertForbidden();
        $this->asDoctor($rival, $w['clinic'])->post(route('doctor.notes.sign', $w['note']))->assertForbidden();
        $this->asDoctor($rival, $w['clinic'])->put(route('doctor.notes.save', $w['appt']), ['chief_complaint' => 'x'])->assertForbidden();
        $this->assertSame('finalized', $w['final']->fresh()->status);
        $this->assertSame('draft', $w['rx']->fresh()->status);
        $this->assertSame('draft', $w['note']->fresh()->status);
    }

    public function test_doctor_history_shows_only_the_doctors_own_clinical_entries_plus_vitals(): void
    {
        $w = $this->world();
        $rival = Fixtures::doctor($w['clinic']);
        Fixtures::appointment($w['patient'], $rival, $w['clinic'], '2030-02-01', '09:00:00', 'COMPLETED');   // rival has treated the patient too
        $rivalAppt = Fixtures::appointment($w['patient'], $rival, $w['clinic'], '2030-02-02', '09:00:00', 'COMPLETED');
        Diagnosis::create(['appointment_id' => $rivalAppt->id, 'doctor_id' => $rival->id, 'patient_id' => $w['patient']->id, 'diagnosis_text' => 'Rival-only diagnosis']);
        Vital::create(['patient_id' => $w['patient']->id, 'recorded_by' => $rival->user_id, 'pulse' => 61, 'recorded_at' => now()]);

        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('doctor.patients.history', $w['patient']))->assertOk()
            ->assertSee('Secret diagnosis')->assertDontSee('Rival-only diagnosis')->assertSee('61');
        $this->asDoctor($rival, $w['clinic'])->get(route('doctor.patients.history', $w['patient']))->assertOk()
            ->assertSee('Rival-only diagnosis')->assertDontSee('Secret diagnosis')->assertDontSee('Secret complaint');
    }

    public function test_receptionist_can_open_issued_prescriptions_and_record_vitals_but_never_see_diagnoses_notes_or_drafts(): void
    {
        $w = $this->world();
        $rec = Fixtures::receptionist($w['clinic']);
        $this->asReceptionist($rec)->get(route('prescriptions.show', $w['final']))->assertOk();
        $this->asReceptionist($rec)->get(route('prescriptions.show', $w['rx']))->assertForbidden();
        $this->asReceptionist($rec)->get(route('doctor.consultation.show', $w['appt']))->assertForbidden();
        $this->asReceptionist($rec)->get(route('doctor.patients.history', $w['patient']))->assertForbidden();
        $this->asReceptionist($rec)->post(route('doctor.diagnoses.store', $w['appt']), ['diagnosis_text' => 'x'])->assertForbidden();
        $this->asReceptionist($rec)->post(route('doctor.notes.sign', $w['note']))->assertForbidden();
        $this->asReceptionist($rec)->get(route('appointments.show', $w['appt']))->assertOk()->assertDontSee('Secret diagnosis')->assertDontSee('Secret complaint')->assertSee('Record vitals (front desk)');
        $this->asReceptionist($rec)->post(route('receptionist.vitals.store', $w['appt']), ['pulse' => 77])->assertSessionHas('status');
        $this->assertSame(1, Vital::where('recorded_by_role', 'receptionist')->count());

        $otherClinicRec = Fixtures::receptionist(Fixtures::clinic());
        $this->asReceptionist($otherClinicRec)->get(route('prescriptions.show', $w['final']))->assertForbidden();
        $this->asReceptionist($otherClinicRec)->post(route('receptionist.vitals.store', $w['appt']), ['pulse' => 77])->assertForbidden();
    }

    public function test_admin_has_no_clinical_access_at_all(): void
    {
        $w = $this->world();
        $admin = Fixtures::user('admin');
        foreach ([route('prescriptions.show', $w['final']), route('prescriptions.print', $w['final']), route('doctor.consultation.show', $w['appt']), route('patient.records.index')] as $url) {
            $this->freshRequest(true);
            $this->actingAs(User::find($admin->id))->get($url)->assertForbidden();
        }
        $this->freshRequest(true);
        $this->actingAs(User::find($admin->id))->post(route('doctor.diagnoses.store', $w['appt']), ['diagnosis_text' => 'x'])->assertForbidden();
    }

    public function test_every_clinical_write_route_has_csrf_auth_role_and_throttle_middleware(): void
    {
        $this->app->make(\Illuminate\Contracts\Http\Kernel::class);   // registers middleware groups
        $names = ['doctor.vitals.store', 'receptionist.vitals.store', 'patient.records.vitals', 'doctor.diagnoses.store', 'doctor.diagnoses.update', 'doctor.diagnoses.destroy',
            'doctor.prescriptions.store', 'doctor.prescriptions.update', 'doctor.prescriptions.items.store', 'doctor.prescriptions.items.destroy', 'doctor.prescriptions.discard',
            'doctor.prescriptions.finalize', 'doctor.prescriptions.cancel', 'doctor.notes.save', 'doctor.notes.sign', 'doctor.notes.addenda', 'doctor.templates.store', 'doctor.templates.destroy'];
        foreach ($names as $name) {
            $route = \Illuminate\Support\Facades\Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $mw = app('router')->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware());
            $this->assertContains(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class, $mw, "$name lacks CSRF");
            $this->assertContains('throttle:clinical-actions', $route->gatherMiddleware(), "$name lacks throttling");
            $this->assertContains('auth', $route->gatherMiddleware(), "$name lacks auth");
            $this->assertNotEmpty(array_filter($route->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'role:')), "$name lacks a role gate");
        }
    }

    public function test_mass_assignment_cannot_set_status_hash_or_ownership_on_prescriptions_and_diagnoses(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $rx = ClinicalFixtures::draft($appt, $doctor, []);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.items.store', $rx), ['medicine_name' => 'Para', 'prescription_id' => 999, 'status' => 'finalized', 'content_hash' => str_repeat('a', 64)]);
        $this->asDoctor($doctor, $clinic)->put(route('doctor.prescriptions.update', $rx), ['notes' => 'n', 'status' => 'finalized', 'doctor_id' => 99, 'patient_id' => 99, 'content_hash' => 'x']);
        $rx->refresh();
        $this->assertSame('draft', $rx->status);
        $this->assertNull($rx->content_hash);
        $this->assertSame($doctor->id, $rx->doctor_id);
        $this->assertSame($patient->id, $rx->patient_id);
        $this->assertSame($rx->id, $rx->prescriptionItems()->firstOrFail()->prescription_id);

        $this->asDoctor($doctor, $clinic)->post(route('doctor.diagnoses.store', $appt), ['diagnosis_text' => 'Cold', 'patient_id' => 999, 'doctor_id' => 999, 'appointment_id' => 999]);
        $dx = Diagnosis::firstOrFail();
        $this->assertSame([$patient->id, $doctor->id, $appt->id], [$dx->patient_id, $dx->doctor_id, $dx->appointment_id]);
    }

    public function test_item_idor_a_doctor_cannot_delete_an_item_of_another_prescription_via_their_own_url(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $mine = ClinicalFixtures::draft($appt, $doctor, ['Mine']);
        $rival = Fixtures::doctor($clinic);
        $theirAppt = Fixtures::appointment(Fixtures::patient(), $rival, $clinic, '2030-01-16', '09:00:00', 'IN_CONSULTATION');
        $theirs = ClinicalFixtures::draft($theirAppt, $rival, ['Theirs']);
        $theirItem = $theirs->prescriptionItems()->first();
        $this->asDoctor($doctor, $clinic)->delete(route('doctor.prescriptions.items.destroy', [$mine, $theirItem]))->assertSessionHas('error');
        $this->assertSame(1, $theirs->prescriptionItems()->count());
    }

    public function test_medicine_search_is_authenticated_doctor_only_escapes_wildcards_and_is_capped(): void
    {
        foreach (range(1, 14) as $i) {
            ClinicalFixtures::medicine("Zeta Drug $i");
        }
        ClinicalFixtures::medicine('100% Pure');
        [$clinic, $doctor] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->getJson(route('doctor.medicines.search', ['q' => 'zeta']))->assertOk()->assertJsonCount(10);
        $this->asDoctor($doctor, $clinic)->getJson(route('doctor.medicines.search', ['q' => 'z']))->assertOk()->assertExactJson([]);
        $this->asDoctor($doctor, $clinic)->getJson(route('doctor.medicines.search', ['q' => '%%']))->assertOk()->assertExactJson([]);   // '%' is literal, not "match everything"
        $this->asDoctor($doctor, $clinic)->getJson(route('doctor.medicines.search', ['q' => '0% P']))->assertOk()->assertJsonCount(1);
        $this->asPatient(Fixtures::patient())->getJson(route('doctor.medicines.search', ['q' => 'zeta']))->assertForbidden();
    }

    public function test_viewing_clinical_data_by_staff_is_audited_with_ids_only(): void
    {
        $w = $this->world();
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('doctor.consultation.show', $w['appt']));
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('prescriptions.show', $w['final']));
        $this->assertTrue(\App\Models\AuditLog::where('action', 'PATIENT_RECORD_VIEWED')->exists());
        $log = \App\Models\AuditLog::where('action', 'PRESCRIPTION_VIEWED')->firstOrFail();
        $this->assertStringContainsString('prescription_id='.$w['final']->id, $log->description);
        $this->assertStringNotContainsString('Ibuprofen', $log->description);
        $this->asPatient($w['patient'])->get(route('prescriptions.show', $w['final']));
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'PRESCRIPTION_VIEWED')->count(), 'own-record views by the patient are not audited');
    }

    public function test_policy_level_clinical_access_matrix(): void
    {
        $w = $this->world();
        $gate = fn (User $u) => \Illuminate\Support\Facades\Gate::forUser($u);
        $patientUser = User::find($w['patient']->user_id);
        $doctorUser = User::find($w['doctor']->user_id);
        $recUser = User::find(Fixtures::receptionist($w['clinic'])->user_id);
        $adminUser = Fixtures::user('admin');
        $this->withSession(['auth.clinic_id' => $w['clinic']->id]);
        $this->assertTrue($gate($patientUser)->allows('viewClinical', $w['patient']));
        $this->assertTrue($gate($doctorUser)->allows('viewClinical', $w['patient']));
        $this->assertFalse($gate($recUser)->allows('viewClinical', $w['patient']), 'receptionists get no clinical history');
        $this->assertFalse($gate($adminUser)->allows('viewClinical', $w['patient']));
        $this->assertTrue($gate($recUser)->allows('viewVitals', $w['patient']));
        $this->assertFalse($gate($adminUser)->allows('viewVitals', $w['patient']));
        $this->assertFalse($gate($recUser)->allows('view', $w['dx']));
        $this->assertFalse($gate($adminUser)->allows('view', $w['note']));
        $this->assertFalse($gate($patientUser)->allows('view', $w['note']), 'consultation notes are doctor-only');
        $this->assertFalse($gate($patientUser)->allows('manage', $w['dx']));
        $deactivated = User::find($w['doctor']->user_id);
        $deactivated->is_active = false;
        $this->assertFalse($gate($deactivated)->allows('view', $w['dx']));
    }
}
