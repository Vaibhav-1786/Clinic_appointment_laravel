<?php

namespace Tests\Feature\Auth;

use App\Mail\OtpCodeMail;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * First-time Terms of Service & Privacy Notice consent: only a BRAND-NEW patient (email registration or first-time Google
 * sign-up) owes it, it is enforced on the server, and nobody else (existing patients, doctors, receptionists, admins) is affected.
 * Google's endpoint is faked: this verifies OUR logic, not a live connection to Google.
 */
class PatientTermsConsentTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private const GOOGLE_EMAIL = 'google.person@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'test-client-id.apps.googleusercontent.com']);
    }

    // ------------------------------------------------------------------ helpers

    private function valid(array $override = []): array
    {
        return array_merge([
            'full_name' => 'Fictional Person',
            'email' => 'fictional.person@example.test',
            'mobile' => '9000000001',
            'password' => 'Str0ng#Passw0rd',
            'password_confirmation' => 'Str0ng#Passw0rd',
        ], $override);
    }

    private function registerNewPatient(array $override = []): User
    {
        $payload = $this->valid($override);
        $this->post(route('register.store'), $payload)->assertRedirect(route('dashboard'));

        return User::where('email', $payload['email'])->firstOrFail();
    }

    private function fakeGoogle(array $claims = []): void
    {
        Http::swap(new HttpFactory());                       // fake() appends stubs and the first match wins: start clean each time
        Http::fake(['oauth2.googleapis.com/*' => Http::response(array_merge([
            'iss' => 'https://accounts.google.com', 'aud' => 'test-client-id.apps.googleusercontent.com',
            'sub' => 'g-123', 'email' => self::GOOGLE_EMAIL, 'email_verified' => 'true',
            'name' => 'Google Person', 'exp' => (string) (time() + 3600),
        ], $claims), 200)]);
    }

    private function googleSignIn(array $extra = [])
    {
        return $this->postJson(route('login.google'), ['credential' => 'tok'] + $extra);
    }

    private function enable2fa(int $userId): void
    {
        DB::table('two_factor_settings')->insert(['user_id' => $userId, 'enabled' => 1]);
    }

    /** Password login that stops at the 2FA challenge; returns the e-mailed code. */
    private function loginToChallenge(User $user): string
    {
        Mail::fake();
        $this->post(route('login.patient'), ['email' => $user->email, 'password' => Fixtures::PASSWORD])->assertRedirect(route('2fa.challenge'));
        $code = null;
        Mail::assertSent(OtpCodeMail::class, function (OtpCodeMail $m) use (&$code) {
            $code = $m->code;

            return true;
        });

        return $code;
    }

    private function assertGatedToTerms(string $url): void
    {
        $this->get($url)->assertRedirect(route('patient.terms.show'));
    }

    private function assertNoModal($response): void
    {
        $response->assertOk()->assertDontSee('id="termsModal"', false);
    }

    private function accept(array $data = ['accept_terms' => '1'])
    {
        return $this->post(route('patient.terms.accept'), $data);
    }

    // ------------------------------------------------------------------ 1. new email registration requires consent

    public function test_new_email_registration_requires_consent_and_shows_the_modal(): void
    {
        $user = $this->registerNewPatient();

        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->terms_consent_pending);
        $this->assertNull($user->terms_accepted_at);
        $this->assertNull($user->terms_version);

        $this->assertGatedToTerms(route('patient.dashboard'));
        $page = $this->get(route('patient.terms.show'))->assertOk();
        $page->assertSee('Terms of Service & Privacy Notice')
            ->assertSee('Before using ClinicConnect, please review and accept the following terms regarding your account, personal information and use of our services.')
            ->assertSee('1. Personal Information Collection')
            ->assertSee('2. Health Information & Responsible Use')
            ->assertSee('3. Data Security & Technology Risks')
            ->assertSee('4. Account Security & User Responsibility')
            ->assertSee('5. Privacy, Third-Party Services & Legal Responsibilities')
            ->assertSee('I have read and agree to the Terms of Service and Privacy Notice.')
            ->assertSee('I Agree & Continue')
            ->assertSee('data-bs-backdrop="static"', false)
            ->assertSee('data-bs-keyboard="false"', false);
        // The checkbox is NOT pre-checked and the button starts disabled; there is no close button and no other way past the gate.
        $html = $page->getContent();
        $this->assertMatchesRegularExpression('/<input[^>]*id="acceptTerms"(?:(?!>).)*>/s', $html);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*id="acceptTerms"[^>]*\schecked/s', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*id="acceptTermsBtn"[^>]*\sdisabled/s', $html);
        $this->assertStringNotContainsString('btn-close', $html);
    }

    // ------------------------------------------------------------------ 2. new Google registration requires consent

    public function test_new_google_registration_requires_consent(): void
    {
        $this->fakeGoogle();

        $this->googleSignIn()->assertOk()->assertJson(['redirect' => route('dashboard')]);

        $user = User::where('email', self::GOOGLE_EMAIL)->firstOrFail();
        $this->assertSame('patient', $user->role);
        $this->assertTrue($user->terms_consent_pending);
        $this->assertAuthenticatedAs($user);
        $this->assertGatedToTerms(route('patient.dashboard'));
        $this->get(route('patient.terms.show'))->assertOk()->assertSee('id="termsModal"', false);
    }

    public function test_google_retry_by_an_unaccepted_new_patient_creates_no_duplicate_and_stays_gated(): void
    {
        $this->fakeGoogle();
        $this->googleSignIn()->assertOk();
        $this->post(route('logout'));
        $this->assertGuest();

        $this->googleSignIn()->assertOk();                        // retry: found by google_id, not created again

        $this->assertSame(1, User::where('email', self::GOOGLE_EMAIL)->count());
        $this->assertSame(1, Patient::count());
        $this->assertTrue(User::where('email', self::GOOGLE_EMAIL)->firstOrFail()->terms_consent_pending);
        $this->assertGatedToTerms(route('patient.dashboard'));
    }

    // ------------------------------------------------------------------ 3. + 4. dashboard before / after acceptance

    public function test_new_patient_cannot_reach_any_patient_page_or_service_before_acceptance(): void
    {
        $this->registerNewPatient();

        foreach ([
            route('dashboard'), route('patient.dashboard'), route('patient.appointments.index'), route('patient.appointments.create'),
            route('patient.profile.show'), route('patient.records.index'), route('patient.family.index'), route('patient.waitlist.index'),
            route('patient.queue'), route('patient.consents.index'), route('patient.sos.index'), route('patient.voice.index'),
            route('notifications.index'), route('account.security'),
        ] as $url) {
            $this->get($url)->assertRedirect(route('patient.terms.show'));
        }

        // State-changing requests are refused too, and nothing is written.
        $this->post(route('patient.family.store'), ['full_name' => 'Blocked Relative', 'relationship' => 'Parent'])->assertRedirect(route('patient.terms.show'));
        $this->assertDatabaseMissing('family_members', ['full_name' => 'Blocked Relative']);

        // JSON / AJAX callers get a 403 that names the consent page, never page data.
        $this->getJson(route('appointments.slots'))->assertStatus(403)->assertJson(['redirect' => route('patient.terms.show')]);
        $this->getJson(route('notifications.counts'))->assertStatus(403);
    }

    public function test_new_patient_can_use_the_dashboard_after_accepting_and_lands_on_the_page_they_asked_for(): void
    {
        $user = $this->registerNewPatient();
        $this->assertGatedToTerms(route('patient.profile.show'));       // remembered as the intended destination

        $this->accept()->assertRedirect(route('patient.profile.show'));

        $this->get(route('patient.dashboard'))->assertOk();
        $this->assertFalse($user->fresh()->terms_consent_pending);
        $this->assertNoModal($this->get(route('patient.dashboard')));
        $this->get(route('patient.terms.show'))->assertRedirect(route('patient.dashboard'));   // nothing left to accept: no loop, no modal
    }

    public function test_acceptance_without_an_earlier_blocked_page_goes_to_the_dashboard(): void
    {
        $this->registerNewPatient();

        $this->accept()->assertRedirect(route('patient.dashboard'));
        $this->get(route('patient.dashboard'))->assertOk();
    }

    public function test_the_gate_never_loops_even_when_every_redirect_is_followed(): void
    {
        $this->registerNewPatient();

        $this->followingRedirects()->get(route('patient.dashboard'))->assertOk()->assertSee('id="termsModal"', false);
        $this->followingRedirects()->get(route('patient.appointments.index'))->assertOk()->assertSee('id="termsModal"', false);
    }

    public function test_registration_welcome_message_survives_the_gate_and_is_shown_after_acceptance(): void
    {
        $this->registerNewPatient();
        $this->assertGatedToTerms(route('patient.dashboard'));
        $this->get(route('patient.terms.show'))->assertOk();

        $this->accept()->assertSessionHas('status', fn ($s) => str_starts_with($s, 'Welcome to ClinicConnect! Your patient ID is PAT'));
    }

    // ------------------------------------------------------------------ 5. + 6. + 7. existing patients are never asked

    public function test_existing_patient_email_login_does_not_show_or_require_the_popup(): void
    {
        $patient = Fixtures::patient();

        $this->post(route('login.patient'), ['email' => $patient->user->email, 'password' => Fixtures::PASSWORD])->assertRedirect(route('dashboard'));

        $this->assertNoModal($this->get(route('patient.dashboard')));
        $this->get(route('patient.appointments.index'))->assertOk();
        $this->get(route('patient.terms.show'))->assertRedirect(route('patient.dashboard'));
        $this->assertFalse($patient->user->fresh()->terms_consent_pending);
        $this->assertNull($patient->user->fresh()->terms_accepted_at);      // nothing is recorded or invented for legacy accounts
    }

    public function test_existing_google_patient_login_does_not_show_or_require_the_popup(): void
    {
        $patient = Fixtures::patient(['email' => self::GOOGLE_EMAIL, 'google_id' => 'g-123']);
        $this->fakeGoogle();

        $this->googleSignIn()->assertOk();

        $this->assertAuthenticatedAs($patient->user);
        $this->assertNoModal($this->get(route('patient.dashboard')));
        $this->assertFalse($patient->user->fresh()->terms_consent_pending);
    }

    public function test_existing_patient_linked_to_google_for_the_first_time_is_not_a_new_registration(): void
    {
        $patient = Fixtures::patient(['email' => self::GOOGLE_EMAIL]);
        $this->fakeGoogle();

        $this->googleSignIn()->assertOk();

        $user = $patient->user->fresh();
        $this->assertSame('g-123', $user->google_id);                       // linked
        $this->assertSame(1, User::where('email', self::GOOGLE_EMAIL)->count());
        $this->assertFalse($user->terms_consent_pending);                   // existing account, so no consent step
        $this->assertDatabaseMissing('audit_logs', ['user_id' => $user->id, 'action' => 'REGISTER_GOOGLE']);
        $this->assertNoModal($this->get(route('patient.dashboard')));
    }

    // ------------------------------------------------------------------ 8. 9. 10. other roles unaffected

    public function test_doctor_login_is_unaffected(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);

        $this->post(route('login.doctor'), ['staff_id' => $doctor->doctor_code, 'clinic_id' => $clinic->clinic_code, 'password' => Fixtures::PASSWORD])
            ->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('doctor.dashboard'));
        $this->get(route('doctor.dashboard'))->assertOk()->assertDontSee('id="termsModal"', false);
    }

    public function test_receptionist_login_is_unaffected(): void
    {
        $clinic = Fixtures::clinic();
        $rec = Fixtures::receptionist($clinic);

        $this->post(route('login.receptionist'), ['staff_id' => $rec->receptionist_code, 'clinic_id' => $clinic->clinic_code, 'password' => Fixtures::PASSWORD])
            ->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('receptionist.dashboard'));
        $this->get(route('receptionist.dashboard'))->assertOk()->assertDontSee('id="termsModal"', false);
    }

    public function test_admin_login_is_unaffected(): void
    {
        $admin = Fixtures::user('admin');

        $this->post(route('login.admin'), ['email' => $admin->email, 'password' => Fixtures::PASSWORD])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('id="termsModal"', false);
    }

    public function test_staff_are_never_gated_even_if_the_flag_were_somehow_set_on_their_row(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic, [], ['terms_consent_pending' => true]);
        $admin = Fixtures::user('admin', ['terms_consent_pending' => true]);

        $this->assertFalse($doctor->user->requiresTermsConsent());
        $this->assertFalse($admin->requiresTermsConsent());

        $this->post(route('login.admin'), ['email' => $admin->email, 'password' => Fixtures::PASSWORD]);
        $this->get(route('admin.dashboard'))->assertOk();
        $this->freshRequest(true);
        $this->post(route('login.doctor'), ['staff_id' => $doctor->doctor_code, 'clinic_id' => $clinic->clinic_code, 'password' => Fixtures::PASSWORD]);
        $this->get(route('doctor.dashboard'))->assertOk();
    }

    public function test_consent_page_and_accept_endpoint_are_patient_only(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $rec = Fixtures::receptionist($clinic);
        $admin = Fixtures::user('admin');

        $this->asDoctor($doctor, $clinic)->get(route('patient.terms.show'))->assertForbidden();
        $this->asDoctor($doctor, $clinic)->accept()->assertForbidden();
        $this->asReceptionist($rec)->get(route('patient.terms.show'))->assertForbidden();
        $this->asReceptionist($rec)->accept()->assertForbidden();
        $this->freshRequest(true);
        $this->actingAs($admin)->get(route('patient.terms.show'))->assertForbidden();
        $this->actingAs($admin)->accept()->assertForbidden();

        foreach ([$doctor->user, $rec->user, $admin] as $u) {
            $this->assertNull($u->fresh()->terms_accepted_at);
            $this->assertFalse($u->fresh()->terms_consent_pending);
        }
    }

    // ------------------------------------------------------------------ 11. checkbox is mandatory on the server

    public function test_consent_cannot_be_submitted_without_the_required_checkbox(): void
    {
        $user = $this->registerNewPatient();
        $this->get(route('patient.terms.show'))->assertOk();

        foreach ([[], ['accept_terms' => '0'], ['accept_terms' => ''], ['accept_terms' => 'false'], ['accept_terms' => 'no']] as $payload) {
            $this->accept($payload)->assertRedirect(route('patient.terms.show'))->assertSessionHasErrors('accept_terms');
        }
        $this->postJson(route('patient.terms.accept'), [])->assertStatus(422)->assertJsonValidationErrors('accept_terms');

        $fresh = $user->fresh();
        $this->assertTrue($fresh->terms_consent_pending);
        $this->assertNull($fresh->terms_accepted_at);
        $this->assertNull($fresh->terms_version);
        $this->assertGatedToTerms(route('patient.dashboard'));
        $this->assertDatabaseMissing('audit_logs', ['user_id' => $user->id, 'action' => 'CONSENT_TERMS_ACCEPTED']);

        // The error is shown next to the checkbox when the patient lands back on the page.
        $this->from(route('patient.terms.show'))->accept([])->assertSessionHasErrors('accept_terms');
        $this->followingRedirects()->accept([])->assertSee('Please tick the box to confirm that you have read and agree before continuing.');
    }

    // ------------------------------------------------------------------ 12. client-side manipulation cannot bypass the gate

    public function test_client_side_values_cannot_bypass_the_server_side_gate(): void
    {
        $user = $this->registerNewPatient();

        // Hidden fields, query strings, headers and cookies that a browser (or an attacker) controls are all ignored.
        $tamper = ['terms_consent_pending' => 0, 'terms_accepted' => 1, 'accept_terms' => 1, 'is_new_user' => 'false', 'consent' => 'accepted'];
        $this->withCookies(['terms_accepted' => '1', 'consent_accepted' => 'true'])->withHeaders(['X-Terms-Accepted' => '1', 'X-Is-New-User' => '0'])
            ->get(route('patient.dashboard', $tamper))->assertRedirect(route('patient.terms.show'));
        $this->put(route('patient.profile.update'), $tamper)->assertRedirect(route('patient.terms.show'));
        $this->get(route('patient.terms.show', ['terms_accepted' => 1]))->assertOk()->assertSee('id="termsModal"', false);
        $this->assertTrue($user->fresh()->terms_consent_pending);

        // Mass-assignment: consent columns cannot be set (or cleared) through the registration form.
        $this->post(route('logout'));
        $other = $this->registerNewPatient(['email' => 'second.person@example.test', 'terms_consent_pending' => 0, 'terms_accepted_at' => '2020-01-01 00:00:00', 'terms_version' => '9.9', 'privacy_version' => '9.9']);
        $this->assertTrue($other->terms_consent_pending);
        $this->assertNull($other->terms_accepted_at);
        $this->assertNull($other->terms_version);
    }

    public function test_a_client_supplied_new_user_flag_does_not_decide_google_consent(): void
    {
        $this->fakeGoogle();
        // "is_new_user=false" cannot hide the modal from a brand-new Google patient ...
        $this->googleSignIn(['is_new_user' => false, 'terms_consent_pending' => false])->assertOk();
        $this->assertTrue(User::where('email', self::GOOGLE_EMAIL)->firstOrFail()->terms_consent_pending);
        $this->assertGatedToTerms(route('patient.dashboard'));

        // ... and "is_new_user=true" cannot make an existing patient owe it.
        $this->post(route('logout'));
        $existing = Fixtures::patient(['email' => 'long.time@example.test', 'google_id' => 'g-999']);
        $this->fakeGoogle(['sub' => 'g-999', 'email' => 'long.time@example.test']);
        $this->googleSignIn(['is_new_user' => true, 'terms_consent_pending' => true])->assertOk();
        $this->assertFalse($existing->user->fresh()->terms_consent_pending);
        $this->get(route('patient.dashboard'))->assertOk();
    }

    public function test_the_accept_endpoint_is_patient_only_and_only_ever_touches_the_signed_in_account(): void
    {
        // Guest
        $this->post(route('patient.terms.accept'), ['accept_terms' => 1])->assertRedirect();
        $this->assertGuest();

        // Another outstanding patient cannot be accepted for by passing their id.
        $victim = Fixtures::patient(['terms_consent_pending' => true])->user;
        $mine = $this->registerNewPatient();
        $this->accept(['accept_terms' => 1, 'user_id' => $victim->id, 'id' => $victim->id])->assertRedirect();
        $this->assertTrue($victim->fresh()->terms_consent_pending);
        $this->assertNull($victim->fresh()->terms_accepted_at);
        $this->assertFalse($mine->fresh()->terms_consent_pending);
    }

    // ------------------------------------------------------------------ 13. versions + timestamp + audit

    public function test_acceptance_stores_versions_timestamp_ip_and_user_agent_once(): void
    {
        $user = $this->registerNewPatient();
        $this->travelTo($now = now()->startOfSecond());

        $this->withHeader('User-Agent', 'PHPUnit-Consent-Agent/1.0')->accept()->assertRedirect();

        $fresh = $user->fresh();
        $this->assertFalse($fresh->terms_consent_pending);
        $this->assertSame('1.0', $fresh->terms_version);
        $this->assertSame('1.0', $fresh->privacy_version);
        $this->assertSame(User::TERMS_VERSION, $fresh->terms_version);
        $this->assertSame(User::PRIVACY_VERSION, $fresh->privacy_version);
        $this->assertTrue($fresh->terms_accepted_at->equalTo($now));
        $this->assertSame('127.0.0.1', $fresh->consent_ip);
        $this->assertSame('PHPUnit-Consent-Agent/1.0', $fresh->consent_user_agent);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'CONSENT_TERMS_ACCEPTED', 'module' => 'Consent']);

        // A repeated or concurrent submit (second tab, double click) records nothing new.
        $this->travel(10)->minutes();
        $this->withHeader('User-Agent', 'Another-Agent')->accept()->assertRedirect();
        $again = $user->fresh();
        $this->assertTrue($again->terms_accepted_at->equalTo($now));
        $this->assertSame('PHPUnit-Consent-Agent/1.0', $again->consent_user_agent);
        $this->assertSame(1, DB::table('audit_logs')->where('user_id', $user->id)->where('action', 'CONSENT_TERMS_ACCEPTED')->count());
    }

    public function test_a_very_long_user_agent_is_truncated_not_rejected(): void
    {
        $user = $this->registerNewPatient();

        $this->withHeader('User-Agent', str_repeat('A', 600))->accept()->assertRedirect();

        $this->assertSame(255, strlen($user->fresh()->consent_user_agent));
    }

    public function test_a_new_terms_version_asks_again_only_patients_with_a_recorded_older_acceptance(): void
    {
        $legacy = Fixtures::patient()->user;                                           // never recorded anything: unaffected by any bump
        $old = Fixtures::patient(['terms_accepted_at' => now(), 'terms_version' => '0.9', 'privacy_version' => '1.0'])->user;
        $current = Fixtures::patient(['terms_accepted_at' => now(), 'terms_version' => User::TERMS_VERSION, 'privacy_version' => User::PRIVACY_VERSION])->user;
        $oldDoctor = Fixtures::user('doctor', ['terms_accepted_at' => now(), 'terms_version' => '0.1', 'privacy_version' => '0.1']);

        $this->assertFalse($legacy->requiresTermsConsent());
        $this->assertTrue($old->requiresTermsConsent());
        $this->assertFalse($current->requiresTermsConsent());
        $this->assertFalse($oldDoctor->requiresTermsConsent());

        // The re-prompted patient is gated, and accepting brings the stored versions up to date.
        $this->freshRequest(true);
        $this->actingAs($old);
        $this->assertGatedToTerms(route('patient.dashboard'));
        $this->accept()->assertRedirect();
        $this->assertSame(User::TERMS_VERSION, $old->fresh()->terms_version);
        $this->assertFalse($old->fresh()->requiresTermsConsent());
    }

    // ------------------------------------------------------------------ 14. logout / login again

    public function test_logout_and_login_again_after_acceptance_do_not_show_the_popup(): void
    {
        $user = $this->registerNewPatient();
        $this->accept()->assertRedirect();

        $this->post(route('logout'))->assertRedirect(route('login.show', 'patient'));
        $this->assertGuest();
        $this->post(route('login.patient'), ['email' => $user->email, 'password' => 'Str0ng#Passw0rd'])->assertRedirect(route('dashboard'));

        $this->assertNoModal($this->get(route('patient.dashboard')));
        $this->assertSame(1, DB::table('audit_logs')->where('user_id', $user->id)->where('action', 'CONSENT_TERMS_ACCEPTED')->count());
    }

    public function test_logout_is_never_blocked_and_an_unaccepted_patient_is_asked_again_at_next_login(): void
    {
        $user = $this->registerNewPatient();
        $this->assertGatedToTerms(route('patient.dashboard'));

        $this->post(route('logout'))->assertRedirect(route('login.show', 'patient'));
        $this->assertGuest();

        $this->post(route('login.patient'), ['email' => $user->email, 'password' => 'Str0ng#Passw0rd'])->assertRedirect(route('dashboard'));
        $this->assertGatedToTerms(route('patient.dashboard'));                 // closing the browser never counted as acceptance
    }

    public function test_language_and_theme_switches_still_work_while_consent_is_outstanding(): void
    {
        $this->registerNewPatient();

        $this->post(route('locale.update'), ['locale' => 'hi'])->assertRedirectContains('/');
        $this->assertDatabaseHas('users', ['email' => 'fictional.person@example.test', 'preferred_language' => 'hi']);
        $this->postJson(route('account.theme'), ['theme' => 'dark'])->assertOk()->assertJson(['theme' => 'dark']);

        // The legal text has no reviewed Hindi/Gujarati version yet: it falls back to English and never shows raw keys.
        $this->withSession(['locale' => 'gu'])->get(route('patient.terms.show'))->assertOk()
            ->assertSee('Terms of Service & Privacy Notice')->assertDontSee('consent.title')->assertDontSee('consent.s1_body');
    }

    // ------------------------------------------------------------------ 15. 2FA keeps working

    public function test_existing_patient_with_two_factor_logs_in_without_the_popup(): void
    {
        $user = Fixtures::patient()->user;
        $this->enable2fa($user->id);

        $code = $this->loginToChallenge($user);
        $this->assertGuest();
        $this->post(route('2fa.verify'), ['otp' => $code])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNoModal($this->get(route('patient.dashboard')));
    }

    public function test_new_patient_with_two_factor_still_completes_the_challenge_and_is_then_asked_for_consent(): void
    {
        $user = $this->registerNewPatient();
        $this->post(route('logout'));
        $user->password_hash = Hash::make(Fixtures::PASSWORD);                 // known test password for the helper
        $user->save();
        $this->enable2fa($user->id);

        $code = $this->loginToChallenge($user);
        $this->assertGuest();                                                   // password alone still does not log in
        $this->get(route('2fa.challenge'))->assertOk();                         // the challenge page is not gated (guest)
        $this->post(route('2fa.verify'), ['otp' => $code])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertGatedToTerms(route('patient.dashboard'));
        $this->accept()->assertRedirect();
        $this->get(route('patient.dashboard'))->assertOk();
    }

    public function test_account_security_page_is_reachable_only_after_acceptance_so_two_factor_cannot_be_toggled_early(): void
    {
        $user = $this->registerNewPatient();

        $this->post(route('account.two-factor'), ['enabled' => 1, 'current_password' => 'Str0ng#Passw0rd'])->assertRedirect(route('patient.terms.show'));
        $this->assertDatabaseMissing('two_factor_settings', ['user_id' => $user->id]);

        $this->accept()->assertRedirect();
        $this->post(route('account.two-factor'), ['enabled' => 1, 'current_password' => 'Str0ng#Passw0rd'])->assertSessionHas('status');
        $this->assertDatabaseHas('two_factor_settings', ['user_id' => $user->id, 'enabled' => 1]);
    }

    // ------------------------------------------------------------------ existing data safety

    public function test_the_migration_leaves_existing_rows_untouched_and_defaults_to_not_pending(): void
    {
        $patient = Fixtures::patient();
        $row = DB::table('users')->where('id', $patient->user_id)->first();

        $this->assertEquals(0, $row->terms_consent_pending);
        $this->assertNull($row->terms_accepted_at);
        $this->assertNull($row->terms_version);
        $this->assertNull($row->privacy_version);
        $this->assertNull($row->consent_ip);
        $this->assertNull($row->consent_user_agent);
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('patient_consents', 'terms_version'));   // the medical-consent tables are not reused
    }
}
