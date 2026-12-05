<?php

namespace App\Policies;

use App\Models\Clinic;
use App\Models\User;

/** Clinic onboarding/management is an admin-only area; the public clinic directory (ClinicController) is unauthenticated and unaffected. */
class ClinicPolicy
{
    public function manage(User $user): bool
    {
        return $user->is_active && $user->role === User::ROLE_ADMIN;
    }

    public function view(User $user, Clinic $clinic): bool
    {
        return $this->manage($user);
    }

    public function update(User $user, Clinic $clinic): bool
    {
        return $this->manage($user);
    }
}
