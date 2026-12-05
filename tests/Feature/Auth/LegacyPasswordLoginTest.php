<?php

namespace Tests\Feature\Auth;

use App\Services\Auth\PasswordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Users migrated from the Flask database can log in and are silently upgraded to bcrypt. */
class LegacyPasswordLoginTest extends TestCase
{
    use RefreshDatabase;

    private const PLAIN = 'Test#Pass12345';
    private const SCRYPT = 'scrypt:32768:8:1$tr7R4wiE6dJhBUnS$04c43a3eade8ec28c9a1d655284e1c2d2081ca5fb93712cb5a06c3a811ce43da85a9d728be5d098d812300651b2801a6eed10e3f6c0de89ed6aef4d84af60f1e';
    private const PBKDF2 = 'pbkdf2:sha256:1000000$M20BT5zWE2bNeU8R$88810ddd05493cf037b98beec5c57c244d11ab3d42c4f20b28dd77df046b4347';

    public function test_pbkdf2_user_logs_in_and_hash_is_upgraded(): void
    {
        $user = Fixtures::patient(['password_hash' => self::PBKDF2])->user;

        $this->post(route('login.patient'), ['email' => $user->email, 'password' => self::PLAIN])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertStringStartsWith('$2y$', $user->fresh()->password_hash);
    }

    public function test_wrong_password_does_not_change_a_legacy_hash(): void
    {
        $user = Fixtures::patient(['password_hash' => self::PBKDF2])->user;

        $this->post(route('login.patient'), ['email' => $user->email, 'password' => 'Wrong#Pass12345'])->assertSessionHasErrors('email');

        $this->assertSame(self::PBKDF2, $user->fresh()->password_hash);
        $this->assertGuest();
    }

    public function test_scrypt_user_logs_in_when_ffi_is_available(): void
    {
        if (! (new PasswordService)->scryptAvailable()) {
            $this->markTestSkipped('PHP FFI + libcrypto not available in this runtime.');
        }
        $user = Fixtures::patient(['password_hash' => self::SCRYPT])->user;

        $this->post(route('login.patient'), ['email' => $user->email, 'password' => self::PLAIN])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertStringStartsWith('$2y$', $user->fresh()->password_hash);
    }

    public function test_the_same_bridge_serves_staff_logins(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic, [], ['password_hash' => self::PBKDF2]);

        $this->post(route('login.doctor'), ['staff_id' => $doctor->doctor_code, 'clinic_id' => $clinic->clinic_code, 'password' => self::PLAIN])->assertRedirect(route('dashboard'));
        $this->assertStringStartsWith('$2y$', $doctor->user->fresh()->password_hash);
    }
}
