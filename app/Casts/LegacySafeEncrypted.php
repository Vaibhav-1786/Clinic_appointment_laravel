<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Encrypts on write. On read it decrypts, but if the stored value is not an encrypted payload (a legacy plaintext row from the
 * original application) it returns the value as-is. Run `php artisan billing:encrypt-insurance` to encrypt legacy rows.
 */
class LegacySafeEncrypted implements CastsAttributes
{
    public function get($model, string $key, $value, array $attributes)
    {
        if ($value === null || $value === '') {
            return $value;
        }
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return $value;
        }
    }

    public function set($model, string $key, $value, array $attributes)
    {
        return ($value === null || $value === '') ? $value : Crypt::encryptString((string) $value);
    }
}
