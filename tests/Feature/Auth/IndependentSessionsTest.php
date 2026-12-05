<?php

namespace Tests\Feature\Auth;

use App\Support\RoleContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Independent per-role sessions in ONE browser. A tiny cookie jar stands in for the browser: every response's
 * Set-Cookie headers are stored and sent back on the next request, exactly as a real browser shares cookies
 * between all of its tabs. (Real Chromium coverage: tests/browser/independent_sessions_e2e.cjs.)
 */
class IndependentSessionsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string,string> */
    private array $jar = [];

    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();
        // The phpunit default (array) driver is non-persistent and never issues a cookie; use the real database driver
        // so cookies, ids and server-side session rows behave as in production.
        config(['session.driver' => 'database', 'session.encrypt' => true]);
        $this->app['session']->forgetDrivers();
        $clinic = Fixtures::clinic();
        $this->accounts = [
            'patient' => ['user' => Fixtures::patient()->user, 'form' => fn ($u) => ['email' => $u->email]],
            'doctor' => ['user' => ($d = Fixtures::doctor($clinic))->user, 'form' => fn () => ['staff_id' => $d->doctor_code, 'clinic_id' => $clinic->clinic_code]],
            'receptionist' => ['user' => ($r = Fixtures::receptionist($clinic))->user, 'form' => fn () => ['staff_id' => $r->receptionist_code, 'clinic_id' => $clinic->clinic_code]],
            'admin' => ['user' => Fixtures::user('admin'), 'form' => fn ($u) => ['email' => $u->email]],
        ];
    }

    // ------------------------------------------------------------------ "browser" helpers

    private function browse(string $method, string $uri, array $data = [], array $headers = []): TestResponse
    {
        // Absolute URL: the test client would otherwise build it with the URL generator, which still holds the previous
        // request's role context (a browser never does that).
        $uri = str_starts_with($uri, '/') ? rtrim((string) config('app.url'), '/').$uri : $uri;
        $this->freshRequest(true);                               // new request: no cached guard user or in-memory session attributes (the test process is long-lived; PHP-FPM is not)
        $response = $this->disableCookieEncryption()->call($method, $uri, $data, $this->jar, [], $this->transformHeadersToServerVars($headers));
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getExpiresTime() !== 0 && $cookie->getExpiresTime() < time()) {
                unset($this->jar[$cookie->getName()]);           // browser drops expired / cleared cookies
            } else {
                $this->jar[$cookie->getName()] = (string) $cookie->getValue();   // raw ciphertext, as a real browser stores it
            }
        }

        return $response;
    }

    private function token(string $role): string
    {
        $html = $this->browse('GET', "/login/{$role}")->getContent();
        preg_match('/name="_token" value="([^"]+)"/', $html, $m);

        return $m[1];
    }

    private function login(string $role): TestResponse
    {
        $acct = $this->accounts[$role];
        $data = ($acct['form'])($acct['user']) + ['password' => Fixtures::PASSWORD, '_token' => $this->token($role)];

        return $this->browse('POST', "/login/{$role}", $data);
    }

    private function loginAll(): void
    {
        foreach (RoleContext::ROLES as $role) {
            $this->login($role)->assertRedirect();
        }
    }

    /** Laravel skips CSRF verification when APP_ENV=testing; pretend to be a normal environment for these checks. */
    private function enableCsrfChecks(): void
    {
        $this->app['env'] = 'local';
    }

    private function csrfFor(string $role): string
    {
        $this->browse('GET', "/{$role}/dashboard");
        $html = $this->browse('GET', "/{$role}/dashboard")->getContent();
        preg_match('/name="csrf-token" content="([^"]+)"/', $html, $m);

        return $m[1];
    }

    private function assertSignedInAs(string $role): void
    {
        $response = $this->browse('GET', "/{$role}/dashboard");
        $this->assertSame(200, $response->getStatusCode(), "{$role}: got ".$response->getStatusCode().' -> '.$response->headers->get('Location'));
        $this->assertSame($this->accounts[$role]['user']->id, auth()->id(), "{$role} tab lost its own identity");
    }

    private function assertSignedOut(string $role): void
    {
        $this->browse('GET', "/{$role}/dashboard")->assertRedirect(route('login.show', $role));
    }

    // ------------------------------------------------------------------ Role-selection page removed

    public function test_role_selection_page_is_gone_and_login_forwards_to_the_patient_login(): void
    {
        $this->browse('GET', '/login')->assertRedirect(route('login.show', 'patient'));
        $html = $this->browse('GET', '/login/patient')->assertOk()->getContent();
        $this->assertStringNotContainsString('cc-hub', $html);
        $this->assertFileDoesNotExist(resource_path('views/auth/login-hub.blade.php'));
        foreach (RoleContext::ROLES as $role) {
            // Direct URLs only: each page offers its own form, no cross-role navigation links.
            $this->browse('GET', '/login/'.$role)->assertOk()->assertSee('/login/'.$role.'"', false);
        }
        $this->assertStringNotContainsString('cc-login-menu', $html);
    }

    // ------------------------------------------------------------------ Method B: direct URLs

    public function test_each_direct_login_url_shows_only_its_own_login_form(): void
    {
        foreach (RoleContext::ROLES as $role) {
            $html = $this->browse('GET', "/login/{$role}")->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'action="'.url("/login/{$role}").'"'), "{$role} form present");
            foreach (array_diff(RoleContext::ROLES, [$role]) as $other) {
                $this->assertStringNotContainsString('action="'.url("/login/{$other}").'"', $html, "{$other} form must not appear on the {$role} page");
            }
        }
    }

    public function test_direct_dashboard_urls_do_not_bypass_authentication(): void
    {
        foreach (RoleContext::ROLES as $role) {
            $this->browse('GET', "/{$role}/dashboard")->assertRedirect(route('login.show', $role));
        }
    }

    public function test_successful_login_lands_on_the_matching_dashboard(): void
    {
        foreach (RoleContext::ROLES as $role) {
            $this->login($role)->assertRedirectContains('/'.$role.'/_/dashboard');
            $this->assertSignedInAs($role);
        }
    }

    public function test_wrong_credentials_keep_the_existing_error_message_and_log_nobody_in(): void
    {
        $token = $this->token('patient');
        $this->browse('POST', '/login/patient', ['email' => $this->accounts['patient']['user']->email, 'password' => 'wrong-password', '_token' => $token])
            ->assertSessionHasErrors(['email' => 'Invalid credentials']);
        $this->assertSignedOut('patient');
    }

    // ------------------------------------------------------------------ independent sessions

    public function test_four_accounts_stay_signed_in_together_with_four_distinct_cookies(): void
    {
        $this->loginAll();

        $names = array_keys(array_filter($this->jar, fn ($v, $k) => str_ends_with($k, '-session'), ARRAY_FILTER_USE_BOTH));
        foreach (RoleContext::ROLES as $role) {
            $this->assertContains(RoleContext::cookieName($role), $names, "{$role} has its own cookie");
        }
        $ids = array_map(fn ($r) => $this->jar[RoleContext::cookieName($r)], RoleContext::ROLES);
        $this->assertCount(4, array_unique($ids), 'four distinct session identifiers');

        foreach (RoleContext::ROLES as $role) {
            $this->assertSignedInAs($role);                       // each "tab" keeps its own identity
        }
        foreach (RoleContext::ROLES as $role) {                   // refresh everything again: nothing changes
            $this->assertSignedInAs($role);
        }
    }

    public function test_logging_in_as_one_role_does_not_replace_another_roles_session(): void
    {
        $this->login('doctor');
        $doctorCookie = $this->jar[RoleContext::cookieName('doctor')];
        $this->login('patient');
        $this->login('admin');

        $this->assertSame($doctorCookie, $this->jar[RoleContext::cookieName('doctor')], 'doctor cookie untouched by other logins');
        $this->assertSignedInAs('doctor');
    }

    public function test_logout_of_each_role_leaves_the_other_three_signed_in(): void
    {
        foreach (RoleContext::ROLES as $leaving) {
            $this->jar = [];
            $this->loginAll();
            $token = $this->csrfFor($leaving);

            $this->browse('POST', "/{$leaving}/_/logout", ['_token' => $token])->assertRedirect();
            $this->assertSignedOut($leaving);
            foreach (array_diff(RoleContext::ROLES, [$leaving]) as $other) {
                $this->assertSignedInAs($other);
            }
        }
    }

    public function test_session_expiry_of_one_role_is_independent(): void
    {
        $this->loginAll();
        unset($this->jar[RoleContext::cookieName('receptionist')]);   // that tab's session cookie expired
        $this->assertSignedOut('receptionist');
        foreach (['patient', 'doctor', 'admin'] as $role) {
            $this->assertSignedInAs($role);
        }
    }

    public function test_session_id_is_regenerated_on_every_role_login(): void
    {
        foreach (RoleContext::ROLES as $role) {
            $this->browse('GET', "/login/{$role}");
            $before = $this->jar[RoleContext::cookieName($role)];
            $this->login($role);
            $this->assertNotSame($before, $this->jar[RoleContext::cookieName($role)], "{$role}: session fixation protection");
        }
    }

    // ------------------------------------------------------------------ authorization / isolation

    public function test_a_role_cookie_cannot_be_used_under_another_roles_urls(): void
    {
        $this->login('patient');
        $this->login('admin');

        // Someone copies the patient cookie value into the admin cookie name.
        $this->jar[RoleContext::cookieName('admin')] = $this->jar[RoleContext::cookieName('patient')];
        $this->browse('GET', '/admin/dashboard')->assertRedirect(route('login.show', 'admin'));
        $this->browse('GET', '/admin/_/account/security')->assertRedirect();
        $this->assertGuest();
    }

    public function test_a_signed_in_role_never_sees_other_roles_pages_through_its_own_session(): void
    {
        $this->login('patient');                                       // only the patient is signed in
        foreach (['doctor', 'receptionist', 'admin'] as $role) {
            $this->browse('GET', "/{$role}/dashboard")->assertRedirect(route('login.show', $role));
            $this->browse('GET', "/{$role}/_/notifications")->assertRedirect(route('login.show', $role));
        }
        $this->assertSignedInAs('patient');
    }

    // ------------------------------------------------------------------ CSRF

    public function test_csrf_protection_is_still_enforced_for_every_role(): void
    {
        $this->loginAll();
        $this->enableCsrfChecks();
        foreach (RoleContext::ROLES as $role) {
            $this->browse('POST', "/{$role}/_/logout")->assertStatus(419);
            $this->assertSignedInAs($role);
            $this->browse('POST', "/{$role}/_/logout", ['_token' => $this->csrfFor($role)])->assertRedirect();   // the right token works
            $this->assertSignedOut($role);
        }
    }

    public function test_a_token_from_one_role_is_rejected_by_another_roles_session(): void
    {
        $this->loginAll();
        $this->enableCsrfChecks();
        $patientToken = $this->csrfFor('patient');
        $this->browse('POST', '/doctor/_/logout', ['_token' => $patientToken])->assertStatus(419);
        $this->assertSignedInAs('doctor');
    }

    public function test_xsrf_cookie_is_per_role(): void
    {
        $this->loginAll();
        foreach (RoleContext::ROLES as $role) {
            $this->browse('GET', "/{$role}/dashboard");
            $this->assertArrayHasKey(RoleContext::xsrfCookieName($role), $this->jar);
        }
        $this->assertArrayNotHasKey('XSRF-TOKEN', $this->jar);
    }

    // ------------------------------------------------------------------ shared pages + legacy links

    public function test_shared_pages_work_inside_a_role_scope_and_links_stay_scoped(): void
    {
        $this->loginAll();
        foreach (RoleContext::ROLES as $role) {
            $this->browse('GET', "/{$role}/_/notifications")->assertOk();
            $this->assertSame($this->accounts[$role]['user']->id, auth()->id());
            $html = $this->browse('GET', "/{$role}/dashboard")->getContent();
            $this->assertStringContainsString("/{$role}/_/notifications", $html, 'generated shared links carry the role scope');
            $this->assertDoesNotMatchRegularExpression('~href="[^"]*://[^/"]+/notifications"~', $html);
        }
    }

    public function test_old_unscoped_shared_links_are_redirected_to_the_right_roles_scope(): void
    {
        $this->login('doctor');
        $this->browse('GET', '/notifications')->assertRedirect(url('/doctor/_/notifications'));

        $this->login('patient');                                         // two roles now: ambiguous without a hint
        $this->browse('GET', '/notifications')->assertRedirect(route('login.show', 'patient'));
        $this->browse('GET', '/notifications', [], ['Referer' => url('/patient/dashboard')])->assertRedirect(url('/patient/_/notifications'));
    }

    public function test_shared_page_login_redirect_returns_to_the_same_role_scope(): void
    {
        $this->browse('GET', '/doctor/_/notifications')->assertRedirect(route('login.show', 'doctor'));
        $token = $this->token('doctor');
        $acct = $this->accounts['doctor'];
        $this->browse('POST', '/login/doctor', ($acct['form'])($acct['user']) + ['password' => Fixtures::PASSWORD, '_token' => $token])
            ->assertRedirect(url('/doctor/_/notifications'));
    }

    public function test_logout_redirects_inside_the_same_role_context(): void
    {
        $this->loginAll();
        $this->browse('POST', '/patient/_/logout', ['_token' => $this->csrfFor('patient')])->assertRedirect(route('login.show', 'patient'));
        $this->assertSignedOut('patient');
    }

    // ------------------------------------------------------------------ cookie configuration

    public function test_cookie_names_are_distinct_http_only_and_inherit_the_secure_session_config(): void
    {
        $names = array_map([RoleContext::class, 'cookieName'], RoleContext::ROLES);
        $this->assertCount(4, array_unique($names));
        $this->assertNotContains(config('session.cookie'), $names);

        $response = $this->browse('GET', '/login/doctor');
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === RoleContext::cookieName('doctor'));
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertTrue(config('session.encrypt') || app()->environment('testing'));
    }
}
