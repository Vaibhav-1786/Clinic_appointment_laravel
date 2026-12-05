<?php

namespace Tests\Feature\Integrations;

use App\Mail\IdRecoveryMail;
use App\Models\AccountRecoveryToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Milestone 11: Doctor ID / Receptionist ID / Clinic ID recovery. Mail is faked (no real SMTP delivery is verified). */
class IdRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const GENERIC = 'If an account matches that email address, we have sent a link. It works once and expires soon.';

    private function request(string $kind, string $email)
    {
        $this->freshRequest(true);

        return $this->post(route('recovery.send', $kind), ['email' => $email]);
    }

    /** Returns the raw token from the single mail that was sent. */
    private function tokenFromMail(): string
    {
        $url = null;
        Mail::assertSent(IdRecoveryMail::class, function (IdRecoveryMail $m) use (&$url) {
            $url = $m->url;

            return true;
        });
        $this->assertNotNull($url);

        return basename(parse_url($url, PHP_URL_PATH));
    }

    public function test_request_forms_render_for_guests(): void
    {
        foreach (['doctor', 'receptionist', 'clinic'] as $k) {
            $this->get(route('recovery.request', $k))->assertOk()->assertSee('name="email"', false);
        }
        $this->get('/forgot-patient-id')->assertNotFound();
    }

    public function test_login_pages_link_to_recovery(): void
    {
        $this->get(route('login.show', 'doctor'))->assertSee(route('recovery.request', 'doctor'), false);
        $this->get(route('login.show', 'receptionist'))->assertSee(route('recovery.request', 'receptionist'), false);
    }

    public function test_doctor_gets_a_link_only_mail_and_reveals_the_id_once(): void
    {
        Mail::fake();
        $clinic = Fixtures::clinic();
        $doc = Fixtures::doctor($clinic);
        $hashBefore = $doc->user->password_hash;

        $this->request('doctor', $doc->user->email)->assertSessionHas('status', self::GENERIC);
        $token = $this->tokenFromMail();

        // The mail carries a link only: no ID, no password.
        Mail::assertSent(IdRecoveryMail::class, function (IdRecoveryMail $m) use ($doc) {
            $html = $m->render();

            return ! str_contains($html, $doc->doctor_code) && ! str_contains($html, 'Password') && str_contains($html, '/recover-id/');
        });

        // Only the hash is stored.
        $row = AccountRecoveryToken::query()->firstOrFail();
        $this->assertSame(hash('sha256', $token), $row->token_hash);
        $this->assertStringNotContainsString($token, json_encode($row->getAttributes()));

        // GET does not consume; POST reveals once.
        $this->get(route('recovery.show', $token))->assertOk()->assertSee('Show my ID once')->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('recovery.show', $token))->assertOk()->assertSee('Show my ID once');
        $this->post(route('recovery.reveal', $token))->assertOk()->assertSee($doc->doctor_code)->assertHeader('Cache-Control', 'no-store, private');
        $this->post(route('recovery.reveal', $token))->assertOk()->assertDontSee($doc->doctor_code)->assertSee('invalid, has expired');
        $this->get(route('recovery.show', $token))->assertSee('invalid, has expired')->assertDontSee($doc->doctor_code);

        $this->assertSame($hashBefore, $doc->user->fresh()->password_hash, 'ID recovery must never change the password');
    }

    public function test_receptionist_and_clinic_recovery(): void
    {
        Mail::fake();
        $clinic = Fixtures::clinic();
        $rec = Fixtures::receptionist($clinic);

        $this->request('receptionist', $rec->user->email);
        $t1 = $this->tokenFromMail();
        $this->post(route('recovery.reveal', $t1))->assertSee($rec->receptionist_code);

        Mail::fake();
        $this->request('clinic', $rec->user->email);
        $t2 = $this->tokenFromMail();
        $this->post(route('recovery.reveal', $t2))->assertSee($clinic->clinic_code);
    }

    public function test_doctor_clinic_recovery_lists_only_their_active_clinics(): void
    {
        Mail::fake();
        $a = Fixtures::clinic();
        $b = Fixtures::clinic();
        $other = Fixtures::clinic();
        $doc = Fixtures::doctor($a);
        \App\Models\ClinicDoctor::create(['clinic_id' => $b->id, 'doctor_id' => $doc->id]);

        $this->request('clinic', $doc->user->email);
        $this->post(route('recovery.reveal', $this->tokenFromMail()))
            ->assertSee($a->clinic_code)->assertSee($b->clinic_code)->assertDontSee($other->clinic_code);
    }

    public function test_public_response_is_identical_for_unknown_wrong_role_and_inactive_accounts_and_no_mail_is_sent(): void
    {
        Mail::fake();
        $clinic = Fixtures::clinic();
        $patient = Fixtures::patient();
        $admin = Fixtures::user('admin');
        $rec = Fixtures::receptionist($clinic);
        $inactive = Fixtures::doctor($clinic, [], ['is_active' => false]);
        $unapproved = Fixtures::doctor($clinic, ['verification_status' => 'PENDING']);

        $cases = [
            ['doctor', 'nobody@example.test'],
            ['doctor', $patient->user->email],
            ['doctor', $admin->email],
            ['doctor', $rec->user->email],          // receptionist asking for a doctor ID
            ['receptionist', $inactive->user->email],
            ['doctor', $inactive->user->email],
            ['doctor', $unapproved->user->email],
            ['clinic', $patient->user->email],
        ];
        $responses = [];
        foreach ($cases as [$kind, $email]) {
            $r = $this->request($kind, $email);
            $responses[] = [$r->getStatusCode(), $r->headers->get('Location'), session('status')];
        }
        $this->assertCount(1, array_unique(array_map('json_encode', $responses)), 'every case must look the same');
        Mail::assertNothingSent();
        $this->assertSame(0, AccountRecoveryToken::query()->count());
    }

    public function test_match_and_no_match_responses_are_identical(): void
    {
        Mail::fake();
        $doc = Fixtures::doctor(Fixtures::clinic());
        $hit = $this->request('doctor', $doc->user->email);
        $miss = $this->request('doctor', 'ghost@example.test');
        $this->assertSame($hit->getStatusCode(), $miss->getStatusCode());
        $this->assertSame($hit->headers->get('Location'), $miss->headers->get('Location'));
    }

    public function test_input_validation(): void
    {
        Mail::fake();
        $this->freshRequest(true);
        $this->post(route('recovery.send', 'doctor'), [])->assertSessionHasErrors('email');
        $this->post(route('recovery.send', 'doctor'), ['email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->post(route('recovery.send', 'doctor'), ['email' => ['a@b.c']])->assertSessionHasErrors('email');
        $this->post(route('recovery.send', 'doctor'), ['email' => str_repeat('a', 160).'@example.test'])->assertSessionHasErrors('email');
        $this->post('/forgot-patient-id', ['email' => 'a@b.test'])->assertNotFound();
        Mail::assertNothingSent();
    }

    public function test_csrf_protection_applies_and_nothing_is_exempt(): void
    {
        // Laravel disables CSRF while unit-testing, so assert the middleware is on the routes and has no exemptions.
        foreach (['recovery.send', 'recovery.reveal'] as $name) {
            $route = \Illuminate\Support\Facades\Route::getRoutes()->getByName($name);
            $this->assertContains('web', $route->gatherMiddleware(), "$name must be in the web group");
        }
        $web = app(\Illuminate\Contracts\Http\Kernel::class)->getMiddlewareGroups()['web'];
        $this->assertContains(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class, $web);
        $this->assertSame([], (new \ReflectionClass(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class))->getDefaultProperties()['except'] ?? []);
    }

    public function test_expired_token_is_refused_and_cannot_be_used(): void
    {
        Mail::fake();
        $doc = Fixtures::doctor(Fixtures::clinic());
        $this->request('doctor', $doc->user->email);
        $token = $this->tokenFromMail();

        $this->travel(31)->minutes();
        $this->get(route('recovery.show', $token))->assertSee('invalid, has expired');
        $this->post(route('recovery.reveal', $token))->assertSee('invalid, has expired')->assertDontSee($doc->doctor_code);
    }

    public function test_a_new_request_invalidates_the_previous_link(): void
    {
        Mail::fake();
        $doc = Fixtures::doctor(Fixtures::clinic());
        $this->request('doctor', $doc->user->email);
        $first = $this->tokenFromMail();
        Mail::fake();
        RateLimiter::clear('x');
        $this->request('doctor', $doc->user->email);
        $second = $this->tokenFromMail();

        $this->assertNotSame($first, $second);
        $this->post(route('recovery.reveal', $first))->assertDontSee($doc->doctor_code);
        $this->post(route('recovery.reveal', $second))->assertSee($doc->doctor_code);
    }

    public function test_token_for_one_account_never_reveals_another_accounts_id(): void
    {
        Mail::fake();
        $c = Fixtures::clinic();
        $a = Fixtures::doctor($c);
        $b = Fixtures::doctor($c);
        $this->request('doctor', $a->user->email);
        $token = $this->tokenFromMail();
        $this->post(route('recovery.reveal', $token))->assertSee($a->doctor_code)->assertDontSee($b->doctor_code);
    }

    public function test_a_token_issued_for_one_purpose_only_reveals_that_purpose(): void
    {
        Mail::fake();
        $clinic = Fixtures::clinic();
        $doc = Fixtures::doctor($clinic);
        $this->request('clinic', $doc->user->email);
        $this->post(route('recovery.reveal', $this->tokenFromMail()))->assertSee($clinic->clinic_code)->assertDontSee($doc->doctor_code);
    }

    public function test_garbage_and_oversized_tokens_are_handled(): void
    {
        $this->get(route('recovery.show', 'abc'))->assertOk()->assertSee('invalid, has expired');
        $this->post(route('recovery.reveal', str_repeat('a', 300)))->assertOk()->assertSee('invalid, has expired');
        $this->get('/recover-id/bad!token')->assertNotFound();
    }

    public function test_requests_are_rate_limited_per_address_and_per_target(): void
    {
        Mail::fake();
        $doc = Fixtures::doctor(Fixtures::clinic());
        $codes = [];
        for ($i = 0; $i < 4; $i++) {
            $codes[] = $this->request('doctor', $doc->user->email)->getStatusCode();
        }
        $this->assertSame(429, end($codes), 'the 4th request within a minute must be throttled');
        $this->assertLessThanOrEqual(3, count(Mail::sent(IdRecoveryMail::class)));
    }

    public function test_a_failing_mailer_does_not_leak_details_and_the_response_stays_generic(): void
    {
        $doc = Fixtures::doctor(Fixtures::clinic());
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down for '.$doc->user->email));
        \Illuminate\Support\Facades\Log::spy();
        $this->request('doctor', $doc->user->email)->assertSessionHas('status', self::GENERIC);
        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->withArgs(fn ($msg, $ctx = []) => ! str_contains(json_encode($ctx), $doc->user->email))->once();
    }

    public function test_audit_entries_hold_no_email_or_token(): void
    {
        Mail::fake();
        $doc = Fixtures::doctor(Fixtures::clinic());
        $this->request('doctor', $doc->user->email);
        $token = $this->tokenFromMail();
        $this->post(route('recovery.reveal', $token));
        $rows = \App\Models\AuditLog::query()->whereIn('action', ['ID_RECOVERY_REQUESTED', 'ID_RECOVERY_USED'])->get();
        $this->assertCount(2, $rows);
        foreach ($rows as $r) {
            $this->assertStringNotContainsString($token, $r->description);
            $this->assertStringNotContainsString($doc->user->email, $r->description);
        }
    }

    public function test_links_are_forced_to_https_when_configured(): void
    {
        Mail::fake();
        config(['clinicconnect.recovery.force_https' => true, 'app.url' => 'http://clinic.example.test']);
        \Illuminate\Support\Facades\URL::forceRootUrl('http://clinic.example.test');
        $doc = Fixtures::doctor(Fixtures::clinic());
        $this->request('doctor', $doc->user->email);
        Mail::assertSent(IdRecoveryMail::class, fn (IdRecoveryMail $m) => str_starts_with($m->url, 'https://clinic.example.test/recover-id/'));
    }

    public function test_prune_removes_only_long_expired_tokens(): void
    {
        $u = Fixtures::user('doctor');
        $mk = fn (string $h, $exp) => AccountRecoveryToken::query()->create(['user_id' => $u->id, 'purpose' => 'doctor_id', 'token_hash' => $h, 'expires_at' => $exp]);
        $mk(str_repeat('a', 64), now()->subDays(3));
        $mk(str_repeat('b', 64), now()->addMinutes(5));
        $this->artisan('recovery:prune')->assertSuccessful();
        $this->assertSame(1, AccountRecoveryToken::query()->count());
    }

    public function test_password_reset_flow_is_untouched(): void
    {
        $this->get(route('password.request'))->assertOk()->assertSee('Reset your password');
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('password.email'));
    }
}
