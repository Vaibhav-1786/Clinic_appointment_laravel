<?php

namespace App\Policies;

use App\Models\DoctorApplication;
use App\Models\User;

class DoctorApplicationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role === User::ROLE_ADMIN;
    }

    public function view(User $user, DoctorApplication $application): bool
    {
        return $this->viewAny($user);
    }

    public function review(User $user, DoctorApplication $application): bool
    {
        return $this->viewAny($user);
    }
}
