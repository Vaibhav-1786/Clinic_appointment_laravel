<?php

namespace App\Services\Auth;

use FFI;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * Password verification with a bridge for hashes created by the original Flask app.
 *
 * Werkzeug (3.0.x) wrote hashes as  "<method>$<salt>$<hex>":
 *   - scrypt:N:r:p$salt$hex        (Werkzeug >= 3 default)
 *   - pbkdf2:sha256:ITER$salt$hex  (Werkzeug < 3 default)
 *
 * PBKDF2 is verified natively. scrypt has no native PHP verifier, so it is verified through
 * OpenSSL's EVP_PBE_scrypt via PHP FFI when available (requires `ffi.enable=true` under a web
 * SAPI). When it is not available the hash is reported as "unverifiable" and the user must use
 * "Forgot password". Successful legacy logins are re-hashed to Laravel's hasher (bcrypt).
 */
class PasswordService
{
    private const DUMMY_BCRYPT = '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    public function make(string $plain): string
    {
        return Hash::make($plain);
    }

    public function verify(string $plain, ?string $hash): bool
    {
        if ($hash === null || $hash === '') {
            return false;
        }
        if ($this->isLaravelHash($hash)) {
            return Hash::check($plain, $hash);
        }
        if (str_starts_with($hash, 'pbkdf2:')) {
            return $this->verifyPbkdf2($plain, $hash);
        }
        if (str_starts_with($hash, 'scrypt:')) {
            return $this->verifyScrypt($plain, $hash);
        }

        return false;
    }

    public function needsRehash(?string $hash): bool
    {
        if ($hash === null || $hash === '') {
            return false;
        }

        return ! $this->isLaravelHash($hash) || Hash::needsRehash($hash);
    }

    public function isLegacy(?string $hash): bool
    {
        return is_string($hash) && (str_starts_with($hash, 'pbkdf2:') || str_starts_with($hash, 'scrypt:'));
    }

    /** Can this hash be verified in the current runtime? */
    public function canVerify(?string $hash): bool
    {
        if (! $this->isLegacy($hash)) {
            return $hash !== null && $hash !== '';
        }
        if (str_starts_with($hash, 'scrypt:')) {
            return $this->scryptAvailable();
        }

        return true;
    }

    /** Burn comparable time when the account does not exist (reduces user-enumeration timing signal). */
    public function dummyVerify(string $plain): void
    {
        Hash::check($plain, self::DUMMY_BCRYPT);
    }

    private function isLaravelHash(string $hash): bool
    {
        return str_starts_with($hash, '$2y$') || str_starts_with($hash, '$argon2i') || str_starts_with($hash, '$argon2id');
    }

    private function verifyPbkdf2(string $plain, string $hash): bool
    {
        $parts = explode('$', $hash);
        if (count($parts) !== 3) {
            return false;
        }
        [$method, $salt, $expected] = $parts;
        $m = explode(':', $method);
        if (count($m) !== 3 || ! ctype_digit($m[2]) || ! in_array($m[1], hash_hmac_algos(), true)) {
            return false;
        }
        $iterations = (int) $m[2];
        if ($iterations < 1 || $iterations > 5_000_000) {   // cap work factor: stored hash is data, not trusted code
            return false;
        }

        return hash_equals($expected, hash_pbkdf2($m[1], $plain, $salt, $iterations, 0, false));
    }

    private function verifyScrypt(string $plain, string $hash): bool
    {
        if (! $this->scryptAvailable()) {
            return false;
        }
        $parts = explode('$', $hash);
        if (count($parts) !== 3) {
            return false;
        }
        [$method, $salt, $expected] = $parts;
        $m = explode(':', $method);
        if (count($m) !== 4 || ! ctype_digit($m[1].$m[2].$m[3])) {
            return false;
        }
        [$n, $r, $p] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        if ($n < 2 || ($n & ($n - 1)) !== 0 || $n > 1 << 17 || $r < 1 || $r > 16 || $p < 1 || $p > 4) {
            return false;                                    // bounded parameters (memory/CPU DoS guard)
        }
        $len = intdiv(strlen($expected), 2);
        if ($len < 16 || $len > 128) {
            return false;
        }
        try {
            $ffi = $this->ffi();
            $key = FFI::new("unsigned char[$len]");
            $ok = $ffi->EVP_PBE_scrypt($plain, strlen($plain), $salt, strlen($salt), $n, $r, $p, 132 * $n * $r * $p, $key, $len);
            if ($ok !== 1) {
                return false;
            }

            return hash_equals($expected, bin2hex(FFI::string($key, $len)));
        } catch (Throwable) {
            return false;
        }
    }

    public function scryptAvailable(): bool
    {
        try {
            return $this->ffi() !== null;
        } catch (Throwable) {
            return false;
        }
    }

    private function ffi(): ?FFI
    {
        static $ffi = false;
        if ($ffi === false) {
            $ffi = null;
            if (extension_loaded('ffi') && class_exists(FFI::class)) {
                foreach (['libcrypto.so.3', 'libcrypto.so.1.1', 'libcrypto.so', 'libcrypto.dylib'] as $lib) {
                    try {
                        $ffi = FFI::cdef('int EVP_PBE_scrypt(const char *pass, size_t passlen, const char *salt, size_t saltlen, uint64_t N, uint64_t r, uint64_t p, uint64_t maxmem, unsigned char *key, size_t keylen);', $lib);
                        break;
                    } catch (Throwable) {
                        $ffi = null;
                    }
                }
            }
        }

        return $ffi;
    }
}
