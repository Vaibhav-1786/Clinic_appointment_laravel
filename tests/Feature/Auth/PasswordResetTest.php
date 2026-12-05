<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPasswordLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use ReflectionProperty;
use Tests\Support\Fixtures;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const NEW = 'Brand#NewPass99';

    public function test_forgot_password_page_renders(): void
    {
        $this->get(route('password.request'))->assertOk()->assertSee('Reset your password');
    }

    public function test_reset_link_is_sent_for_an_active_account_and_the_token_is_stored_hashed(): void
    {
        Notification::fake();
        $user = Fixtures::patient()->user;

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status', 'If an account exists with this email, a password reset link has been sent.');

        $plain = null;
        Notification::assertSentOnDemand(ResetPasswordLink::class, function ($n, $channels, $notifiable) use ($user, &$plain) {
            $plain = (new ReflectionProperty($n, 'token'))->getValue($n);

            return $notifiable->routes['mail'] === $user->email;
        });

        $stored = DB::table('password_reset_tokens')->where('email', $user->email)->value('token');
        $this->assertNotNull($stored);
        $this->assertNotSame($plain, $stored, 'token must not be stored in plain text');
        $this->assertTrue(Hash::check($plain, $stored));
        $this->assertNull($user->fresh()->reset_token, 'legacy plaintext reset_token column must stay unused');
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'PASSWORD_RESET_REQUESTED']);
    }

    public function test_unknown_and_disabled_accounts_get_the_same_answer_and_no_email(): void
    {
        Notification::fake();
        $disabled = Fixtures::patient(['is_active' => false])->user;

        foreach (['nobody@example.test', $disabled->email] as $email) {
            $this->post(route('password.email'), ['email' => $email])
                ->assertSessionHas('status', 'If an account exists with this email, a password reset link has been sent.');
        }
        Notification::assertNothingSent();
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function test_reset_form_renders_and_password_can_be_reset_once(): void
    {
        $user = Fixtures::patient()->user;
        $token = Password::createToken($user);

        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))->assertOk()->assertSee('Choose a new password');

        $payload = ['token' => $token, 'email' => $user->email, 'password' => self::NEW, 'password_confirmation' => self::NEW];
        $this->post(route('password.update'), $payload)->assertRedirect(route('login.show', 'patient'))->assertSessionHas('status');

        $user->refresh();
        $this->assertTrue(Hash::check(self::NEW, $user->password_hash));
        $this->assertNotNull($user->password_changed_at);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'PASSWORD_RESET_COMPLETED']);
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', $user->email)->count());

        // single use
        $this->post(route('password.update'), $payload)->assertSessionHasErrors('email');

        // can log in with the new password, not with the old one
        $this->post(route('login.patient'), ['email' => $user->email, 'password' => Fixtures::PASSWORD])->assertSessionHasErrors('email');
        $this->post(route('login.patient'), ['email' => $user->email, 'password' => self::NEW])->assertRedirect(route('dashboard'));
    }

    public function test_invalid_token_wrong_email_and_weak_password_are_rejected(): void
    {
        $user = Fixtures::patient()->user;
        $other = Fixtures::patient()->user;
        $token = Password::createToken($user);
        $old = $user->password_hash;

        $this->post(route('password.update'), ['token' => 'bad', 'email' => $user->email, 'password' => self::NEW, 'password_confirmation' => self::NEW])->assertSessionHasErrors('email');
        $this->post(route('password.update'), ['token' => $token, 'email' => $other->email, 'password' => self::NEW, 'password_confirmation' => self::NEW])->assertSessionHasErrors('email');
        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email, 'password' => 'weak', 'password_confirmation' => 'weak'])->assertSessionHasErrors('password');
        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email, 'password' => self::NEW, 'password_confirmation' => 'Mismatch#Pass99'])->assertSessionHasErrors('password');

        $this->assertSame($old, $user->fresh()->password_hash);
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = Fixtures::patient()->user;
        $token = Password::createToken($user);
        $this->travel(61)->minutes();

        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email, 'password' => self::NEW, 'password_confirmation' => self::NEW])->assertSessionHasErrors('email');
    }

    public function test_reset_signs_the_account_out_everywhere(): void
    {
        $user = Fixtures::patient()->user;
        DB::table('sessions')->insert(['id' => 'sess-other-device', 'user_id' => $user->id, 'payload' => 'x', 'last_activity' => time()]);
        $token = Password::createToken($user);

        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email, 'password' => self::NEW, 'password_confirmation' => self::NEW]);

        $this->assertDatabaseMissing('sessions', ['id' => 'sess-other-device']);
    }

    public function test_reset_requests_are_rate_limited(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->post(route('password.email'), ['email' => 'x@example.test'])->assertSessionHas('status');
        }
        $this->post(route('password.email'), ['email' => 'x@example.test'])->assertStatus(429);
    }

    public function test_logged_in_user_changes_password_and_keeps_only_the_current_session(): void
    {
        $user = Fixtures::patient()->user;
        DB::table('sessions')->insert(['id' => 'sess-other-device', 'user_id' => $user->id, 'payload' => 'x', 'last_activity' => time()]);
        $this->post(route('login.patient'), ['email' => $user->email, 'password' => Fixtures::PASSWORD]);

        $this->post(route('account.password'), ['current_password' => Fixtures::PASSWORD, 'new_password' => self::NEW, 'new_password_confirmation' => self::NEW])
            ->assertSessionHasNoErrors()->assertSessionHas('status');

        $this->assertTrue(Hash::check(self::NEW, $user->fresh()->password_hash));
        $this->assertDatabaseMissing('sessions', ['id' => 'sess-other-device']);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'CHANGE_PASSWORD']);
        $this->get(route('account.security'))->assertOk();   // still logged in
    }

    public function test_change_password_validation(): void
    {
        $user = Fixtures::patient()->user;
        $this->actingAs($user);

        $this->post(route('account.password'), ['current_password' => 'WRONG', 'new_password' => self::NEW, 'new_password_confirmation' => self::NEW])
            ->assertSessionHasErrors('current_password', null, 'password');
        $this->post(route('account.password'), ['current_password' => Fixtures::PASSWORD, 'new_password' => 'short', 'new_password_confirmation' => 'short'])
            ->assertSessionHasErrors('new_password', null, 'password');
        $this->post(route('account.password'), ['current_password' => Fixtures::PASSWORD, 'new_password' => Fixtures::PASSWORD, 'new_password_confirmation' => Fixtures::PASSWORD])
            ->assertSessionHasErrors('new_password', null, 'password');

        $this->assertTrue(Hash::check(Fixtures::PASSWORD, $user->fresh()->password_hash));
    }

    public function test_password_change_requires_login(): void
    {
        $this->post(route('account.password'), [])->assertRedirect(route('login.show', 'patient'));
    }
}
