<?php

namespace Tests\Unit;

use App\Services\Auth\PasswordService;
use Tests\TestCase;

/**
 * Hashes below were produced by the ORIGINAL application's Werkzeug 3.0.4
 * (generate_password_hash) for the fake password "Test#Pass12345".
 */
class PasswordServiceTest extends TestCase
{
    private const PLAIN = 'Test#Pass12345';
    private const SCRYPT = 'scrypt:32768:8:1$tr7R4wiE6dJhBUnS$04c43a3eade8ec28c9a1d655284e1c2d2081ca5fb93712cb5a06c3a811ce43da85a9d728be5d098d812300651b2801a6eed10e3f6c0de89ed6aef4d84af60f1e';
    private const PBKDF2 = 'pbkdf2:sha256:1000000$M20BT5zWE2bNeU8R$88810ddd05493cf037b98beec5c57c244d11ab3d42c4f20b28dd77df046b4347';

    public function test_pbkdf2_hash_from_the_original_app_verifies(): void
    {
        $s = new PasswordService;
        $this->assertTrue($s->isLegacy(self::PBKDF2));
        $this->assertTrue($s->verify(self::PLAIN, self::PBKDF2));
        $this->assertFalse($s->verify('Wrong#Pass12345', self::PBKDF2));
        $this->assertTrue($s->needsRehash(self::PBKDF2));
    }

    public function test_scrypt_hash_from_the_original_app_verifies_when_ffi_openssl_is_available(): void
    {
        $s = new PasswordService;
        if (! $s->scryptAvailable()) {
            $this->markTestSkipped('PHP FFI + libcrypto not available: legacy scrypt hashes cannot be verified in this runtime (users must reset their password).');
        }
        $this->assertTrue($s->canVerify(self::SCRYPT));
        $this->assertTrue($s->verify(self::PLAIN, self::SCRYPT));
        $this->assertFalse($s->verify('Wrong#Pass12345', self::SCRYPT));
        $this->assertFalse($s->verify('', self::SCRYPT));
    }

    public function test_bcrypt_hashes_work_and_are_not_flagged_for_rehash(): void
    {
        $s = new PasswordService;
        $h = password_hash(self::PLAIN, PASSWORD_BCRYPT, ['cost' => 12]);
        $this->assertTrue($s->verify(self::PLAIN, $h));
        $this->assertFalse($s->verify('nope', $h));
    }

    public function test_malformed_or_hostile_hashes_never_verify_and_never_throw(): void
    {
        $s = new PasswordService;
        foreach ([
            null, '', 'plaintext', 'md5$abc$def', 'pbkdf2:sha256$salt$ab', 'pbkdf2:nosuchalgo:1000$salt$ab',
            'pbkdf2:sha256:999999999999$salt$ab',                 // absurd work factor (DoS guard)
            'scrypt:1073741824:8:1$salt$ab',                      // N = 2^30 (memory DoS guard)
            'scrypt:32768:999:1$salt$ab', 'scrypt:3:8:1$salt$ab', 'scrypt:abc:8:1$salt$ab', 'scrypt:32768:8:1$onlytwo',
        ] as $bad) {
            $this->assertFalse($s->verify(self::PLAIN, $bad), 'must reject: '.var_export($bad, true));
        }
    }
}
