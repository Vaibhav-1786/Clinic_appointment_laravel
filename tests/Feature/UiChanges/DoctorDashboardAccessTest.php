<?php

namespace Tests\Feature\UiChanges;

use App\Models\Patient;
use App\Services\Appointments\ClinicTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Doctor dashboard: who may open it and that it only ever lists this doctor's own appointments at the clinic
 * they are signed in to. Needs the MySQL test database.
 */
class DoctorDashboardAccessTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function named(string $name): Patient
    {
        $p = Fixtures::patient();
        $p->forceFill(['full_name' => $name])->save();

        return $p;
    }

    public function test_guests_go_to_login_and_patients_and_receptionists_are_forbidden(): void
    {
        $this->get(route('doctor.dashboard'))->assertRedirectContains('/login');

        $clinic = Fixtures::clinic();
        $this->asPatient(Fixtures::patient())->get(route('doctor.dashboard'))->assertForbidden();
        $this->asReceptionist(Fixtures::receptionist($clinic))->get(route('doctor.dashboard'))->assertForbidden();
    }

    public function test_a_doctor_sees_only_their_own_appointments_at_the_signed_in_clinic(): void
    {
        $today = ClinicTime::today()->toDateString();
        $clinic = Fixtures::clinic();
        $other = Fixtures::clinic();
        $me = Fixtures::doctor($clinic);
        $colleague = Fixtures::doctor($clinic);

        Fixtures::appointment($this->named('Mine Visible'), $me, $clinic, $today, '09:00:00', 'CONFIRMED');
        Fixtures::appointment($this->named('Colleague Secret'), $colleague, $clinic, $today, '09:30:00', 'CONFIRMED');
        Fixtures::appointment($this->named('Other Clinic Secret'), $me, $other, $today, '10:00:00', 'CONFIRMED');
        Fixtures::appointment($this->named('Cancelled Hidden'), $me, $clinic, $today, '10:30:00', 'CANCELLED');
        Fixtures::appointment($this->named('Tomorrow Hidden'), $me, $clinic, ClinicTime::today()->addDay()->toDateString(), '11:00:00', 'CONFIRMED');

        $res = $this->asDoctor($me, $clinic)->get(route('doctor.dashboard'));

        $res->assertOk()->assertSee('Mine Visible')
            ->assertDontSee('Colleague Secret')->assertDontSee('Other Clinic Secret')
            ->assertDontSee('Cancelled Hidden')->assertDontSee('Tomorrow Hidden')
            ->assertViewHas('today', 1);
    }

    public function test_waiting_and_completed_counts_are_scoped_to_this_doctor(): void
    {
        $today = ClinicTime::today()->toDateString();
        $clinic = Fixtures::clinic();
        $me = Fixtures::doctor($clinic);
        $colleague = Fixtures::doctor($clinic);

        Fixtures::appointment($this->named('Waiting Mine'), $me, $clinic, $today, '09:00:00', 'CHECKED_IN');
        Fixtures::appointment($this->named('Done Mine'), $me, $clinic, $today, '09:30:00', 'COMPLETED');
        Fixtures::appointment($this->named('Waiting Theirs'), $colleague, $clinic, $today, '10:00:00', 'CHECKED_IN');

        $res = $this->asDoctor($me, $clinic)->get(route('doctor.dashboard'));

        $res->assertOk()->assertViewHas('waitingNow', 1)->assertViewHas('completedToday', 1)
            ->assertSee('Waiting Mine')->assertDontSee('Waiting Theirs');
    }

    public function test_the_dashboard_entry_point_sends_a_doctor_to_their_own_dashboard(): void
    {
        $clinic = Fixtures::clinic();
        $this->asDoctor(Fixtures::doctor($clinic), $clinic)->get(route('dashboard'))->assertRedirect(route('doctor.dashboard'));
    }
}
