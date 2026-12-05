<?php

namespace Tests\Feature\UiChanges;

use App\Models\AppointmentRequest;
use App\Models\DoctorApplication;
use App\Services\Appointments\ClinicTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\ClinicalFixtures;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Dashboard redesign: the extra read-only data stays scoped to the signed-in account / clinic, and every dashboard renders. */
class DashboardRenderTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function request(int $patientId, int $doctorId, int $clinicId, string $status = 'PENDING'): AppointmentRequest
    {
        $r = new AppointmentRequest(['patient_id' => $patientId, 'doctor_id' => $doctorId, 'clinic_id' => $clinicId, 'requested_date' => '2030-01-15', 'requested_time' => '10:00:00']);
        $r->status = $status;
        $r->save();

        return $r;
    }

    public function test_patient_dashboard_counts_only_own_open_requests_and_hides_draft_prescriptions(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit('COMPLETED');
        $other = Fixtures::patient();
        $this->request($patient->id, $doctor->id, $clinic->id);
        $this->request($patient->id, $doctor->id, $clinic->id, 'REJECTED');
        $this->request($other->id, $doctor->id, $clinic->id);
        $draft = ClinicalFixtures::draft($appt, $doctor, ['Paracetamol']);

        $res = $this->asPatient($patient)->get(route('patient.dashboard'))->assertOk()->assertSee(__('dashboard.pending_requests'));
        $res->assertViewHas('pendingRequests', 1);
        $res->assertViewHas('recentPrescriptions', fn ($c) => $c->isEmpty());
        $res->assertViewHas('recentVisits', fn ($c) => $c->count() === 1);

        $draft->status = 'finalized';
        $draft->save();
        $this->asPatient($patient)->get(route('patient.dashboard'))->assertViewHas('recentPrescriptions', fn ($c) => $c->count() === 1);
        $this->asPatient($other)->get(route('patient.dashboard'))->assertViewHas('recentPrescriptions', fn ($c) => $c->isEmpty());
    }

    public function test_doctor_dashboard_extras_are_limited_to_this_doctor_and_clinic(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $otherDoctor = Fixtures::doctor($clinic);
        $patient = Fixtures::patient();
        $today = ClinicTime::today()->toDateString();
        Fixtures::appointment($patient, $doctor, $clinic, $today, '09:00:00', 'COMPLETED');
        Fixtures::appointment($patient, $doctor, $clinic, $today, '10:00:00', 'CHECKED_IN');
        Fixtures::appointment($patient, $otherDoctor, $clinic, $today, '11:00:00', 'COMPLETED');
        $this->request($patient->id, $doctor->id, $clinic->id);
        $this->request($patient->id, $otherDoctor->id, $clinic->id);

        $res = $this->asDoctor($doctor, $clinic)->get(route('doctor.dashboard'))->assertOk();
        $res->assertViewHas('completedToday', 1);
        $res->assertViewHas('pendingRequests', 1);
        $res->assertViewHas('waitingList', fn ($c) => $c->count() === 1);
    }

    public function test_receptionist_pending_list_respects_doctor_access_scope(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $patient = Fixtures::patient();
        $this->request($patient->id, $doctor->id, $clinic->id);

        $all = Fixtures::receptionist($clinic, ['access_type' => 'ALL']);
        $this->asReceptionist($all)->get(route('receptionist.dashboard'))->assertOk()->assertViewHas('pendingList', fn ($c) => $c->count() === 1);

        $none = Fixtures::receptionist($clinic, ['access_type' => 'SPECIFIC']);   // no doctors assigned: fails closed
        $this->asReceptionist($none)->get(route('receptionist.dashboard'))->assertOk()->assertViewHas('pendingList', fn ($c) => $c->isEmpty());
    }

    public function test_admin_dashboard_lists_waiting_applications_and_todays_volume(): void
    {
        $admin = Fixtures::user('admin');
        DoctorApplication::create(['full_name' => 'Dr Waiting', 'email' => 'w@example.test', 'clinic_name' => 'Waiting Hospital', 'org_type' => 'hospital', 'status' => 'PENDING']);
        DoctorApplication::create(['full_name' => 'Dr Done', 'email' => 'd@example.test', 'clinic_name' => 'Done Hospital', 'org_type' => 'hospital', 'status' => 'APPROVED']);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Dr Waiting')->assertDontSee('Dr Done')
            ->assertViewHas('recentApplications', fn ($c) => $c->count() === 1)
            ->assertViewHas('appointmentsToday', 0);
    }

    public function test_every_dashboard_renders_the_new_shell_without_raw_translation_keys(): void
    {
        $clinic = Fixtures::clinic();
        $pages = [
            'patient.dashboard' => fn () => $this->asPatient(Fixtures::patient()),
            'doctor.dashboard' => fn () => $this->asDoctor(Fixtures::doctor($clinic), $clinic),
            'receptionist.dashboard' => fn () => $this->asReceptionist(Fixtures::receptionist($clinic)),
        ];
        foreach ($pages as $route => $as) {
            $html = $as()->get(route($route))->assertOk()->getContent();
            $this->assertStringContainsString('class="cc-dash"', $html, $route);
            $this->assertSame(1, substr_count($html, '<h1'), "$route: exactly one h1");
            $this->assertStringNotContainsString('dashboard.pending_requests', $html, "$route: raw key");
        }
    }

    /** Split out of the test above: after the role-scoped requests there, the same test's bare actingAs(admin) is redirected
     *  to the login page (independent role sessions), so this test was already failing against the V3 source on a real DB. */
    public function test_admin_dashboard_renders_the_new_shell_without_raw_translation_keys(): void
    {
        $html = $this->actingAs(Fixtures::user('admin'))->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('class="cc-dash"', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
    }
}
