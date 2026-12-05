<?php

namespace Tests\Feature\Authorization;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private const DASHBOARDS = ['patient' => 'patient.dashboard', 'doctor' => 'doctor.dashboard', 'receptionist' => 'receptionist.dashboard', 'admin' => 'admin.dashboard'];

    /** @return array{0: User, 1: array} user + session data for a role */
    private function actor(string $role): array
    {
        $clinic = Fixtures::clinic();

        return match ($role) {
            'patient' => [Fixtures::patient()->user, []],
            'doctor' => [Fixtures::doctor($clinic)->user, ['auth.clinic_id' => $clinic->id]],
            'receptionist' => [Fixtures::receptionist($clinic)->user, ['auth.clinic_id' => $clinic->id]],
            'admin' => [Fixtures::user('admin'), []],
        };
    }

    public function test_every_role_can_open_only_its_own_dashboard(): void
    {
        foreach (array_keys(self::DASHBOARDS) as $role) {
            [$user, $session] = $this->actor($role);
            foreach (self::DASHBOARDS as $target => $route) {
                $this->freshRequest(true);
                $response = $this->withSession($session)->actingAs($user)->get(route($route));
                $role === $target ? $response->assertOk() : $response->assertForbidden();
            }
            $this->freshRequest(true);
            $this->withSession($session)->actingAs($user)->get(route('dashboard'))->assertRedirect(route(self::DASHBOARDS[$role]));
        }
    }

    public function test_guests_are_sent_to_login_for_every_protected_route(): void
    {
        foreach (array_values(self::DASHBOARDS) as $route) {
            $this->get(route($route))->assertRedirect(route('login.show', explode('.', $route)[0]));
        }
        foreach (['dashboard', 'account.security'] as $route) {
            $this->get(route($route))->assertRedirectContains('/login');
        }
        $this->get(route('patients.show', 1))->assertRedirectContains('/login');
        $this->post(route('account.password'), [])->assertRedirectContains('/login');
        $this->post(route('account.two-factor'), [])->assertRedirectContains('/login');
    }

    public function test_dashboards_show_real_database_numbers(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $rec = Fixtures::receptionist($clinic);
        $patient = Fixtures::patient();
        Fixtures::appointment($patient, $doctor, $clinic, now()->toDateString(), '09:00:00');
        Fixtures::appointment($patient, $doctor, $clinic, now()->toDateString(), '09:30:00');
        Fixtures::appointment($patient, $doctor, $clinic, now()->toDateString(), '10:00:00', 'CANCELLED');   // not counted
        $s = ['auth.clinic_id' => $clinic->id];

        $this->freshRequest(true);
        $this->withSession($s)->actingAs($doctor->user)->get(route('doctor.dashboard'))->assertOk()->assertSee($doctor->full_name)->assertSeeInOrder(['active appointments', '2']);
        $this->freshRequest(true);
        $this->withSession($s)->actingAs($rec->user)->get(route('receptionist.dashboard'))->assertOk()->assertSeeInOrder(['at this clinic', '2']);
        $this->freshRequest(true);
        $this->actingAs($patient->user)->get(route('patient.dashboard'))->assertOk()->assertSee($patient->patient_code)->assertSeeInOrder(['Upcoming appointments', '2']);
        $this->freshRequest(true);
        $this->actingAs(Fixtures::user('admin'))->get(route('admin.dashboard'))->assertOk()->assertSee('Approved clinics');
    }

    public function test_a_deactivated_user_is_signed_out_on_the_next_request(): void
    {
        $patient = Fixtures::patient();
        $this->post(route('login.patient'), ['email' => $patient->user->email, 'password' => Fixtures::PASSWORD]);
        $this->get(route('patient.dashboard'))->assertOk();

        $patient->user->forceFill(['is_active' => false])->save();
        $this->freshRequest();

        $this->get(route('patient.dashboard'))->assertRedirect(route('login.show', 'patient'));
        $this->assertGuest();
    }

    public function test_a_doctor_removed_from_the_clinic_loses_access_immediately(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $this->post(route('login.doctor'), ['staff_id' => $doctor->doctor_code, 'clinic_id' => $clinic->clinic_code, 'password' => Fixtures::PASSWORD]);
        $this->get(route('doctor.dashboard'))->assertOk();

        \App\Models\ClinicDoctor::where('doctor_id', $doctor->id)->update(['status' => 'inactive']);
        $this->freshRequest();

        $this->get(route('doctor.dashboard'))->assertRedirect(route('login.show', 'doctor'));
        $this->assertGuest();
    }

    public function test_a_receptionist_session_without_clinic_scope_is_refused(): void
    {
        $rec = Fixtures::receptionist(Fixtures::clinic());

        $this->actingAs($rec->user)->get(route('receptionist.dashboard'))->assertRedirect(route('login.show', 'receptionist'));   // no auth.clinic_id in session
    }

    public function test_changing_the_password_elsewhere_invalidates_this_session(): void
    {
        $patient = Fixtures::patient();
        $this->post(route('login.patient'), ['email' => $patient->user->email, 'password' => Fixtures::PASSWORD]);
        $this->get(route('patient.dashboard'))->assertOk();

        $patient->user->forceFill(['password_hash' => password_hash('Another#Pass123', PASSWORD_BCRYPT)])->save();
        $this->freshRequest();

        $this->get(route('patient.dashboard'))->assertRedirect(route('login.show', 'patient'));
        $this->assertGuest();
    }

    public function test_unknown_pages_and_errors_render_friendly_pages(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('Page not found');
        $this->actingAs(Fixtures::patient()->user)->get(route('admin.dashboard'))->assertForbidden()->assertSee('Access denied');
    }
}
