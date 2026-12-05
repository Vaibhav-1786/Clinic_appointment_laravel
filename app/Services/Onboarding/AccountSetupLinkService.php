<?php

namespace App\Services\Onboarding;

use App\Models\User;
use Illuminate\Support\Facades\Password;

/**
 * Builds the one-time "set your password" link. It reuses Laravel's own password broker (cryptographically random
 * token, only a hash is stored, configurable expiry via auth.passwords.onboarding.expire, token deleted once used)
 * and the existing password.reset / password.update routes. Calling it again replaces any earlier outstanding
 * token for that e-mail, so a retry can never leave two valid links behind.
 */
class AccountSetupLinkService
{
    public function urlFor(User $user): string
    {
        $token = Password::broker('onboarding')->createToken($user);

        return route('password.reset', ['token' => $token, 'email' => $user->email]);
    }

    public function expiryHours(): int
    {
        return max(1, (int) ceil(((int) config('auth.passwords.onboarding.expire')) / 60));
    }
}
