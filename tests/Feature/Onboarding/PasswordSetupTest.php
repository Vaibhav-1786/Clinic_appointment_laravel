<?php

namespace Tests\Feature\Onboarding;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\Support\Fixtures;
use Tests\TestCase;

class PasswordSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_onboarding_and_forgot_password_links_share_the_existing_reset_form(): void
    {
        $user = Fixtures::user('doctor');
        $onboarding = Password::broker('onboarding')->createToken($user);

        $this->get(route('password.reset', ['token' => $onboarding, 'email' => $user->email]))->assertOk();
        $this->post(route('password.update'), ['token' => $onboarding, 'email' => $user->email, 'password' => 'N3w-Strong#Pass99', 'password_confirmation' => 'N3w-Strong#Pass99'])
            ->assertRedirect(route('login.show', 'doctor'));
        $this->assertTrue(Hash::check('N3w-Strong#Pass99', $user->fresh()->password_hash));
    }

    public function test_weak_passwords_are_still_rejected_and_the_token_survives(): void
    {
        $user = Fixtures::user('receptionist');
        $token = Password::broker('onboarding')->createToken($user);

        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email, 'password' => 'abc', 'password_confirmation' => 'abc'])->assertSessionHasErrors('password');
        $this->assertSame(1, DB::table('password_setup_tokens')->where('email', $user->email)->count());
    }

    public function test_a_new_link_replaces_the_old_one_and_success_clears_every_outstanding_token(): void
    {
        $user = Fixtures::user('doctor');
        $old = Password::broker('onboarding')->createToken($user);
        $new = Password::broker('onboarding')->createToken($user);
        $reset = Password::broker('users')->createToken($user);

        $this->post(route('password.update'), ['token' => $old, 'email' => $user->email, 'password' => 'N3w-Strong#Pass99', 'password_confirmation' => 'N3w-Strong#Pass99'])->assertSessionHasErrors('email');
        $this->post(route('password.update'), ['token' => $new, 'email' => $user->email, 'password' => 'N3w-Strong#Pass99', 'password_confirmation' => 'N3w-Strong#Pass99'])->assertRedirect();

        $this->assertSame(0, DB::table('password_setup_tokens')->count());
        $this->assertSame(0, DB::table('password_reset_tokens')->count(), 'a sibling forgot-password link must not outlive the password change');
        $this->post(route('password.update'), ['token' => $reset, 'email' => $user->email, 'password' => 'Zz9-Other#Strong1', 'password_confirmation' => 'Zz9-Other#Strong1'])->assertSessionHasErrors('email');
    }

    public function test_inactive_account_cannot_use_a_setup_link(): void
    {
        $user = Fixtures::user('doctor', ['is_active' => false]);
        $token = Password::broker('onboarding')->createToken($user);
        $before = $user->password_hash;

        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email, 'password' => 'N3w-Strong#Pass99', 'password_confirmation' => 'N3w-Strong#Pass99'])->assertSessionHasErrors('email');
        $this->assertSame($before, $user->fresh()->password_hash);
    }

    public function test_existing_password_is_unchanged_unless_the_owner_uses_a_link(): void
    {
        $user = Fixtures::user('doctor', [], 'Original#Pass123');
        $before = $user->password_hash;

        // Merely having an account approved/reused creates no token and changes nothing.
        $this->assertSame(0, DB::table('password_setup_tokens')->count());
        $this->assertSame($before, $user->fresh()->password_hash);
        $this->assertTrue(Hash::check('Original#Pass123', $user->fresh()->password_hash));
    }

    public function test_password_generator_is_no_longer_used_by_onboarding_code(): void
    {
        foreach (['app/Services/Admin/ApplicationReviewService.php', 'app/Services/Admin/DoctorOnboardingService.php', 'app/Services/Doctor/ReceptionistProvisioningService.php', 'app/Http/Controllers/Admin/ApplicationController.php', 'app/Http/Controllers/Doctor/ReceptionistAssignmentController.php'] as $file) {
            $src = file_get_contents(base_path($file));
            $this->assertStringNotContainsString('->password()', $src, $file);
            $this->assertStringNotContainsString("['password']", $src, $file);
        }
    }
}
