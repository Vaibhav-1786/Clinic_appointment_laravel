<?php

namespace Tests\Feature\Auth;

use App\Mail\OtpCodeMail;
use App\Models\OtpCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Fixtures;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private function enable2fa(int $userId): void
    {
        DB::table('two_factor_settings')->insert(['user_id' => $userId, 'enabled' => 1]);
    }

    /** Logs in with password only and returns the e-mailed code. */
    private function loginToChallenge($user): string
    {
        Mail::fake();
        $res = $this->post(route('login.patient'), ['email' => $user->email, 'password' => Fixtures::PASSWORD]);
        $res->assertRedirect(route('2fa.challenge'));
        $code = null;
        Mail::assertSent(OtpCodeMail::class, function (OtpCodeMail $m) use (&$code, $user) {
            $code = $m->code;

            return $m->hasTo($user->email);
        });

        return $code;
    }

    public function test_user_can_turn_two_factor_on_and_off_only_with_their_password(): void
    {
        $user = Fixtures::patient()->user;
        $this->actingAs($user);

        $this->post(route('account.two-factor'), ['enabled' => 1, 'current_password' => 'wrong'])->assertSessionHasErrors('current_password', null, 'twofactor');
        $this->assertDatabaseMissing('two_factor_settings', ['user_id' => $user->id]);
        $this->post(route('account.two-factor'), ['enabled' => 1])->assertSessionHasErrors('current_password', null, 'twofactor');

        $this->post(route('account.two-factor'), ['enabled' => 1, 'current_password' => Fixtures::PASSWORD])->assertSessionHas('status');
        $this->assertDatabaseHas('two_factor_settings', ['user_id' => $user->id, 'enabled' => 1]);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'TWO_FACTOR_TOGGLED']);

        $this->post(route('account.two-factor'), ['enabled' => 0, 'current_password' => Fixtures::PASSWORD]);
        $this->assertDatabaseHas('two_factor_settings', ['user_id' => $user->id, 'enabled' => 0]);
    }

    public function test_with_two_factor_on_the_password_alone_does_not_log_in_and_the_code_is_never_exposed(): void
    {
        $user = Fixtures::patient()->user;
        $this->enable2fa($user->id);

        $code = $this->loginToChallenge($user);

        $this->assertGuest();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->get(route('dashboard'))->assertRedirect(route('login.show', 'patient'));

        $page = $this->get(route('2fa.challenge'));
        $page->assertOk()->assertDontSee($code, false);

        $row = OtpCode::firstOrFail();
        $this->assertNotSame($code, $row->otp_hash, 'code stored hashed');
        $this->assertSame(64, strlen($row->pending_token), 'pending token stored as sha256');
        $this->assertSame(0, DB::table('notifications')->count(), 'OTP must not be copied into in-app notifications');
        $this->assertStringNotContainsString($code, json_encode(session()->all()));
    }

    public function test_correct_code_completes_login_once(): void
    {
        $user = Fixtures::patient()->user;
        $this->enable2fa($user->id);
        $code = $this->loginToChallenge($user);

        $this->post(route('2fa.verify'), ['otp' => $code])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull(OtpCode::first()->consumed_at);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'LOGIN_OTP_VERIFIED']);

        // The code cannot be replayed after logout.
        $this->post(route('logout'));
        $this->post(route('2fa.verify'), ['otp' => $code])->assertRedirect(route('login.show', 'patient'));
        $this->assertGuest();
    }

    public function test_wrong_codes_count_down_then_lock_the_challenge(): void
    {
        $user = Fixtures::patient()->user;
        $this->enable2fa($user->id);
        $code = $this->loginToChallenge($user);
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->post(route('2fa.verify'), ['otp' => $wrong])->assertSessionHasErrors(['otp' => 'Incorrect code. 4 attempt(s) remaining.']);
        for ($i = 0; $i < 4; $i++) {
            $this->post(route('2fa.verify'), ['otp' => $wrong]);
        }
        $this->assertSame(5, OtpCode::first()->attempts);

        // Even the right code is refused after 5 failures.
        $this->post(route('2fa.verify'), ['otp' => $code])->assertRedirect(route('login.show', 'patient'));
        $this->assertGuest();
    }

    public function test_expired_code_is_rejected(): void
    {
        $user = Fixtures::patient()->user;
        $this->enable2fa($user->id);
        $code = $this->loginToChallenge($user);
        $this->travel(6)->minutes();

        $this->post(route('2fa.verify'), ['otp' => $code])->assertRedirect(route('login.show', 'patient'))->assertSessionHas('error', 'This code has expired. Please log in again.');
        $this->assertGuest();
    }

    public function test_resend_issues_a_new_code_and_invalidates_the_old_one(): void
    {
        $user = Fixtures::patient()->user;
        $this->enable2fa($user->id);
        $first = $this->loginToChallenge($user);

        Mail::fake();
        $this->post(route('2fa.resend'))->assertSessionHas('status');
        $second = null;
        Mail::assertSent(OtpCodeMail::class, function ($m) use (&$second) { $second = $m->code; return true; });

        if ($first !== $second) {
            $this->post(route('2fa.verify'), ['otp' => $first])->assertSessionHasErrors('otp');
        }
        $this->post(route('2fa.verify'), ['otp' => $second])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_challenge_without_a_pending_login_goes_back_to_login_and_format_is_validated(): void
    {
        $this->get(route('2fa.challenge'))->assertRedirect(route('login.show', 'patient'));
        $this->post(route('2fa.verify'), ['otp' => '123456'])->assertRedirect(route('login.show', 'patient'));

        $user = Fixtures::patient()->user;
        $this->enable2fa($user->id);
        $this->loginToChallenge($user);
        $this->post(route('2fa.verify'), ['otp' => 'abc'])->assertSessionHasErrors('otp');
    }

    public function test_failure_to_send_the_code_does_not_leave_a_usable_challenge(): void
    {
        $user = Fixtures::patient()->user;
        $this->enable2fa($user->id);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));

        $this->post(route('login.patient'), ['email' => $user->email, 'password' => Fixtures::PASSWORD])
            ->assertSessionHasErrors(['email' => 'We could not send your verification code. Please try again later.']);
        $this->assertGuest();
        $this->assertSame(0, OtpCode::count());
    }

    public function test_doctor_two_factor_keeps_the_clinic_scope(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $this->enable2fa($doctor->user_id);
        Mail::fake();

        $this->post(route('login.doctor'), ['staff_id' => $doctor->doctor_code, 'clinic_id' => $clinic->clinic_code, 'password' => Fixtures::PASSWORD])->assertRedirect(route('2fa.challenge'));
        $code = null;
        Mail::assertSent(OtpCodeMail::class, function ($m) use (&$code) { $code = $m->code; return true; });
        $this->post(route('2fa.verify'), ['otp' => $code])->assertRedirect(route('dashboard'));

        $this->assertSame($clinic->id, session('auth.clinic_id'));
        $this->assertSame($doctor->id, session('auth.profile_id'));
    }
}
