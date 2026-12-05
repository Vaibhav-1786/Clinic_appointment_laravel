<?php

namespace App\Policies;

use App\Models\Doctor;
use App\Models\User;
use App\Services\PermissionService;

/** Doctor verification: only an active Admin with `documents.verify` decides; a doctor may only read their OWN status. */
class DoctorPolicy
{
    public function verify(User $user, Doctor $doctor): bool
    {
        return $user->is_active && $user->role === User::ROLE_ADMIN && app(PermissionService::class)->has($user, 'documents.verify');
    }

    public function viewVerification(User $user, Doctor $doctor): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return $user->role === User::ROLE_ADMIN || ($user->role === User::ROLE_DOCTOR && (int) $doctor->user_id === (int) $user->id);
    }
}
