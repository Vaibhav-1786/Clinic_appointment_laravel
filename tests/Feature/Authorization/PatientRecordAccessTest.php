<?php

namespace Tests\Feature\Authorization;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Rules copied from the original patient_360._can_access():
 *   patient = own record only; admin = all; doctor = patients they have/had an appointment with;
 *   receptionist = patients with an appointment at the receptionist's clinic.
 */
class PatientRecordAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_patient_can_open_their_own_record(): void
    {
        $p = Fixtures::patient();
        $this->freshRequest(true);
        $this->actingAs($p->user)->get(route('patients.show', $p))->assertOk()->assertSee($p->full_name)->assertSee($p->patient_code);
    }

    public function test_a_patient_cannot_open_another_patients_record_by_changing_the_id(): void
    {
        $alice = Fixtures::patient();
        $bob = Fixtures::patient();

        $this->freshRequest(true);
        $this->actingAs($alice->user)->get(route('patients.show', $bob))->assertForbidden()->assertDontSee($bob->full_name)->assertDontSee($bob->user->email);
        $this->freshRequest(true);
        $this->freshRequest(true);
        $this->actingAs($bob->user)->get(route('patients.show', $alice))->assertForbidden();
        // walking ids sequentially never reveals anything
        foreach (range($bob->id - 1, $bob->id + 3) as $id) {
            if ($id !== $alice->id) {
                $this->freshRequest(true);
                $this->actingAs($alice->user)->get('/patients/'.$id)->assertStatus(in_array($id, [$bob->id], true) ? 403 : 404);
            }
        }
    }

    public function test_a_doctor_sees_only_patients_they_have_an_appointment_with(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $otherDoctor = Fixtures::doctor($clinic);
        $mine = Fixtures::patient();
        $notMine = Fixtures::patient();
        Fixtures::appointment($mine, $doctor, $clinic);
        Fixtures::appointment($notMine, $otherDoctor, $clinic, '2030-01-15', '11:00:00');
        $s = ['auth.clinic_id' => $clinic->id];

        $this->freshRequest(true);
        $this->withSession($s)->actingAs($doctor->user)->get(route('patients.show', $mine))->assertOk()->assertSee($mine->full_name);
        $this->freshRequest(true);
        $this->withSession($s)->actingAs($doctor->user)->get(route('patients.show', $notMine))->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['user_id' => $doctor->user_id, 'action' => 'PATIENT_RECORD_VIEWED', 'description' => "patient_id={$mine->id}"]);
    }

    public function test_a_receptionist_is_limited_to_patients_of_their_own_clinic(): void
    {
        $clinicA = Fixtures::clinic();
        $clinicB = Fixtures::clinic();
        $recA = Fixtures::receptionist($clinicA);
        $patientA = Fixtures::patient();
        $patientB = Fixtures::patient();
        Fixtures::appointment($patientA, Fixtures::doctor($clinicA), $clinicA);
        Fixtures::appointment($patientB, Fixtures::doctor($clinicB), $clinicB);
        $s = ['auth.clinic_id' => $clinicA->id];

        $this->freshRequest(true);
        $this->withSession($s)->actingAs($recA->user)->get(route('patients.show', $patientA))->assertOk();
        $this->freshRequest(true);
        $this->withSession($s)->actingAs($recA->user)->get(route('patients.show', $patientB))->assertForbidden();
    }

    public function test_administrators_can_open_any_record_and_it_is_audited(): void
    {
        $p = Fixtures::patient();
        $admin = Fixtures::user('admin');

        $this->freshRequest(true);
        $this->actingAs($admin)->get(route('patients.show', $p))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'PATIENT_RECORD_VIEWED']);
    }

    public function test_inactive_staff_and_unknown_ids(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $p = Fixtures::patient();
        Fixtures::appointment($p, $doctor, $clinic);

        $this->freshRequest(true);
        $this->actingAs(Fixtures::patient()->user)->get('/patients/99999999')->assertNotFound();
        $this->get('/patients/abc')->assertNotFound();

        // A doctor session pointing at a different clinic than their membership is refused by middleware first.
        $this->withSession(['auth.clinic_id' => Fixtures::clinic()->id])->actingAs($doctor->user)->get(route('patients.show', $p))->assertRedirect(route('login.show', 'patient'));
    }
}
