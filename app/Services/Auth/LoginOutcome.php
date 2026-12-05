<?php

namespace App\Services\Auth;

use App\Models\User;

/** Result of a credential check: either ready to log in, or waiting for a 2FA code. */
final class LoginOutcome
{
    public function __construct(
        public readonly User $user,
        public readonly string $role,
        public readonly array $claims,          // ['profile_id' => int, 'clinic_id' => ?int]
        public readonly ?string $pendingToken = null,
    ) {}

    public function needsTwoFactor(): bool
    {
        return $this->pendingToken !== null;
    }
}
