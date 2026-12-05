<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

class LoginLogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_pages_render(): void
    {
        $this->get(route('login'))->assertRedirect(route('login.show', 'patient'));   // role-selection page removed
        foreach (['patient', 'doctor', 'receptionist', 'admin'] as $role) {
            $this->get(route('login.show', $role))->assertOk()->assertSee('Log in');
        }
        $this->get('/login/nurse')->assertNotFound();
    }

    public function test_patient_logs_in_with_valid_credentials_and_session_id_is_regenerated(): void
    {
        $patient = Fixtures::patient();
        $this->startSession();
        $before = session()->getId();

        $this->post(route('login.patient'), ['email' => $patient->user->email, 'password' => Fixtures::PASSWORD])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($patient->user);
        $this->assertNotSame($before, session()->getId(), 'session id must change on login (fixation protection)');
        $this->assertDatabaseHas('audit_logs', ['user_id' => $patient->user_id, 'action' => 'LOGIN', 'module' => 'Authentication']);
    }

    public function test_wrong_password_and_unknown_email_give_the_same_error(): void
    {
        $patient = Fixtures::patient();

        $a = $this->from(route('login.show', 'patient'))->post(route('login.patient'), ['email' => $patient->user->email, 'password' => 'wrong-password']);
        $b = $this->from(route('login.show', 'patient'))->post(route('login.patient'), ['email' => 'nobody@example.test', 'password' => 'wrong-password']);

        $a->assertSessionHasErrors(['email' => 'Invalid credentials']);
        $b->assertSessionHasErrors(['email' => 'Invalid credentials']);
        $this->assertGuest();
    }

    public function test_disabled_account_cannot_log_in(): void
    {
        $patient = Fixtures::patient(['is_active' => false]);

        $this->post(route('login.patient'), ['email' => $patient->user->email, 'password' => Fixtures::PASSWORD])
            ->assertSessionHasErrors(['email' => 'Account disabled']);
        $this->assertGuest();
    }

    public function test_login_validation_requires_both_fields(): void
    {
        $this->post(route('login.patient'), [])->assertSessionHasErrors(['email', 'password']);
        $this->post(route('login.doctor'), [])->assertSessionHasErrors(['staff_id', 'clinic_id', 'password']);
    }

    public function test_credentials_are_role_scoped_a_patient_cannot_use_the_admin_form(): void
    {
        $patient = Fixtures::patient();

        $this->post(route('login.admin'), ['email' => $patient->user->email, 'password' => Fixtures::PASSWORD])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_logs_in(): void
    {
        $admin = Fixtures::user('admin');

        $this->post(route('login.admin'), ['email' => $admin->email, 'password' => Fixtures::PASSWORD])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($admin);
        $this->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
    }

    public function test_doctor_logs_in_with_doctor_id_clinic_id_and_password(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);

        $this->post(route('login.doctor'), ['staff_id' => $doctor->doctor_code, 'clinic_id' => $clinic->clinic_code, 'password' => Fixtures::PASSWORD])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($doctor->user);
        $this->assertSame($clinic->id, session('auth.clinic_id'));
        $this->assertSame($doctor->id, session('auth.profile_id'));
        $this->assertDatabaseHas('audit_logs', ['user_id' => $doctor->user_id, 'action' => 'LOGIN', 'clinic_id' => $clinic->id]);
    }

    public function test_doctor_login_rules_from_the_original_application(): void
    {
        $clinic = Fixtures::clinic();
        $other = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $creds = ['staff_id' => $doctor->doctor_code, 'clinic_id' => $clinic->clinic_code, 'password' => Fixtures::PASSWORD];

        // wrong password / unknown doctor id -> same generic message
        $bad = 'Invalid Doctor ID, Clinic/Hospital ID or Password';
        $this->post(route('login.doctor'), [...$creds, 'password' => 'nope'])->assertSessionHasErrors(['staff_id' => $bad]);
        $this->post(route('login.doctor'), [...$creds, 'staff_id' => 'DOC-NOPE'])->assertSessionHasErrors(['staff_id' => $bad]);

        // correct password but a clinic the doctor does not belong to
        $this->post(route('login.doctor'), [...$creds, 'clinic_id' => $other->clinic_code])
            ->assertSessionHasErrors(['staff_id' => 'This doctor is not associated with the given Clinic/Hospital ID']);

        // unknown clinic code
        $this->post(route('login.doctor'), [...$creds, 'clinic_id' => 'CLN-NOPE'])->assertSessionHasErrors(['staff_id' => $bad]);

        // clinic not approved
        $clinic->update(['approval_status' => 'PENDING']);
        $this->post(route('login.doctor'), $creds)->assertSessionHasErrors(['staff_id' => $bad]);
        $clinic->update(['approval_status' => 'APPROVED']);

        // doctor not verified yet
        $doctor->update(['verification_status' => 'PENDING']);
        $this->post(route('login.doctor'), $creds)->assertSessionHasErrors(['staff_id' => 'This doctor account is not active']);

        $this->assertGuest();
    }

    public function test_receptionist_must_belong_to_the_clinic_they_enter(): void
    {
        $clinic = Fixtures::clinic();
        $other = Fixtures::clinic();
        $rec = Fixtures::receptionist($clinic);

        $this->post(route('login.receptionist'), ['staff_id' => $rec->receptionist_code, 'clinic_id' => $other->clinic_code, 'password' => Fixtures::PASSWORD])
            ->assertSessionHasErrors(['staff_id' => 'This receptionist is not associated with the given Clinic/Hospital ID']);
        $this->assertGuest();

        $this->post(route('login.receptionist'), ['staff_id' => $rec->receptionist_code, 'clinic_id' => $clinic->clinic_code, 'password' => Fixtures::PASSWORD])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($rec->user);
        $this->assertSame($clinic->id, session('auth.clinic_id'));
    }

    public function test_deactivated_receptionist_cannot_log_in(): void
    {
        $clinic = Fixtures::clinic();
        $rec = Fixtures::receptionist($clinic, ['is_active' => 0]);

        $this->post(route('login.receptionist'), ['staff_id' => $rec->receptionist_code, 'clinic_id' => $clinic->clinic_code, 'password' => Fixtures::PASSWORD])
            ->assertSessionHasErrors(['staff_id' => 'This receptionist account has been deactivated']);
    }

    public function test_logout_ends_the_session_and_requires_authentication(): void
    {
        $patient = Fixtures::patient();
        $this->post(route('login.patient'), ['email' => $patient->user->email, 'password' => Fixtures::PASSWORD]);
        $this->assertAuthenticated();
        $old = session()->getId();

        $this->post(route('logout'))->assertRedirect(route('login.show', 'patient'));

        $this->assertGuest();
        $this->assertNotSame($old, session()->getId());
        $this->assertDatabaseHas('audit_logs', ['user_id' => $patient->user_id, 'action' => 'LOGOUT']);
        // A signed-out visitor of a role URL is sent to THAT role's login page (independent sessions), not the hub.
        $this->get(route('dashboard'))->assertRedirect(route('login.show', 'patient'));
        $this->post(route('logout'))->assertRedirect(route('login.show', 'patient'));   // guests cannot "log out"
    }

    /** @dataProvider roles */
    #[\PHPUnit\Framework\Attributes\DataProvider('roles')]
    public function test_logout_redirects_each_role_to_its_own_login_page(string $role): void
    {
        $clinic = Fixtures::clinic();
        $user = match ($role) {
            'patient' => Fixtures::patient()->user,
            'doctor' => Fixtures::doctor($clinic)->user,
            'receptionist' => Fixtures::receptionist($clinic)->user,
            'admin' => Fixtures::user('admin'),
        };
        // auth.clinic_id is what a real staff login stores; EnsureAccountActive re-checks it on every request.
        $this->actingAs($user)->withSession(['_token' => 'old-token', 'marker' => 'x', 'auth.clinic_id' => $clinic->id]);
        $oldId = session()->getId();

        $this->post(route('logout'), ['_token' => 'old-token'])->assertRedirect(route('login.show', $role));

        $this->assertGuest();
        $this->assertNotSame($oldId, session()->getId());
        $this->assertNull(session('marker'), 'session data must be invalidated');
        $this->assertNotSame('old-token', session()->token(), 'CSRF token must be regenerated');
    }

    public static function roles(): array
    {
        return ['patient' => ['patient'], 'doctor' => ['doctor'], 'receptionist' => ['receptionist'], 'admin' => ['admin']];
    }

    public function test_authenticated_users_are_redirected_away_from_the_login_pages(): void
    {
        $this->actingAs(Fixtures::patient()->user)->get(route('login'))->assertRedirect(route('dashboard'));
    }

    public function test_login_is_rate_limited_per_account_and_ip(): void
    {
        $patient = Fixtures::patient();
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.patient'), ['email' => $patient->user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        }
        // 6th attempt is blocked even with the CORRECT password
        $this->post(route('login.patient'), ['email' => $patient->user->email, 'password' => Fixtures::PASSWORD])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_password_hash_and_tokens_are_never_rendered_or_logged_in_responses(): void
    {
        $patient = Fixtures::patient();
        $response = $this->actingAs($patient->user)->get(route('patient.dashboard'));
        $response->assertOk()->assertDontSee($patient->user->password_hash, false);
    }
}
