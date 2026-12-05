<?php

namespace Tests\Feature\Auth;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Google's endpoint is faked: this verifies OUR logic, not a live connection to Google. */
class GoogleSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'test-client-id.apps.googleusercontent.com']);
    }

    private function fakeGoogle(array $claims = [], int $status = 200): void
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response(array_merge([
            'iss' => 'https://accounts.google.com', 'aud' => 'test-client-id.apps.googleusercontent.com',
            'sub' => 'g-123', 'email' => 'google.person@example.test', 'email_verified' => 'true',
            'name' => 'Google Person', 'exp' => (string) (time() + 3600),
        ], $claims), $status)]);
    }

    public function test_new_google_user_becomes_a_patient_and_is_logged_in(): void
    {
        $this->fakeGoogle();

        $this->postJson(route('login.google'), ['credential' => 'tok'])->assertOk()->assertJson(['redirect' => route('dashboard')]);

        $user = User::where('email', 'google.person@example.test')->firstOrFail();
        $this->assertSame('patient', $user->role);
        $this->assertSame('g-123', $user->google_id);
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull(Patient::where('user_id', $user->id)->first());
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'REGISTER_GOOGLE']);
        // the random placeholder password must not be guessable/usable
        $this->assertStringStartsWith('$2y$', $user->password_hash);
    }

    public function test_existing_patient_with_same_email_is_linked_not_duplicated(): void
    {
        $patient = Fixtures::patient(['email' => 'google.person@example.test']);
        $this->fakeGoogle();

        $this->postJson(route('login.google'), ['credential' => 'tok'])->assertOk();

        $this->assertSame(1, User::where('email', 'google.person@example.test')->count());
        $this->assertSame('g-123', $patient->user->fresh()->google_id);
        $this->assertAuthenticatedAs($patient->user);
    }

    public function test_google_can_never_log_in_or_create_staff_or_admin_accounts(): void
    {
        $doctor = Fixtures::doctor(Fixtures::clinic(), [], ['email' => 'google.person@example.test']);
        $this->fakeGoogle();

        $this->postJson(route('login.google'), ['credential' => 'tok'])->assertStatus(409)
            ->assertJson(['error' => 'This email is already registered for a different account type']);
        $this->assertGuest();
        $this->assertNull($doctor->user->fresh()->google_id);
    }

    public function test_disabled_patient_is_refused(): void
    {
        Fixtures::patient(['email' => 'google.person@example.test', 'is_active' => false]);
        $this->fakeGoogle();

        $this->postJson(route('login.google'), ['credential' => 'tok'])->assertStatus(403);
        $this->assertGuest();
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $cases = [
            'wrong audience' => ['aud' => 'someone-elses-client-id'],
            'wrong issuer' => ['iss' => 'https://evil.example'],
            'unverified email' => ['email_verified' => 'false'],
            'expired' => ['exp' => (string) (time() - 10)],
            'no subject' => ['sub' => ''],
        ];
        foreach ($cases as $label => $claims) {
            \Illuminate\Support\Facades\Cache::flush();   // the shared login rate limit is tested separately
            $this->fakeGoogle($claims);
            $this->postJson(route('login.google'), ['credential' => 'tok'])->assertStatus(401);
            $this->assertGuest();
        }
        $this->assertSame(0, User::count());

        \Illuminate\Support\Facades\Cache::flush();
        $this->fakeGoogle([], 400);
        $this->postJson(route('login.google'), ['credential' => 'tok'])->assertStatus(401);
        $this->postJson(route('login.google'), [])->assertStatus(401);
    }

    public function test_google_outage_and_missing_configuration_fail_safely(): void
    {
        Http::fake(['oauth2.googleapis.com/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')]);
        $this->postJson(route('login.google'), ['credential' => 'tok'])->assertStatus(503);

        config(['services.google.client_id' => null]);
        $this->postJson(route('login.google'), ['credential' => 'tok'])->assertStatus(503);
        $this->assertGuest();
    }

    public function test_button_is_only_shown_when_configured(): void
    {
        $this->get(route('login.show', 'patient'))->assertSee('google-signin', false);
        $this->get(route('login.show', 'doctor'))->assertDontSee('google-signin', false);
        config(['services.google.client_id' => null]);
        $this->get(route('login.show', 'patient'))->assertDontSee('google-signin', false);
    }
}
