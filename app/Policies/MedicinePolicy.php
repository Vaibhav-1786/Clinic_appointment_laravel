<?php

namespace App\Policies;

use App\Models\User;

/** Catalogue management is an administrator task. Doctors only SEARCH the active catalogue while prescribing (existing route); nobody else sees these screens. */
class MedicinePolicy
{
    public function manage(User $user): bool
    {
        return $user->is_active && $user->role === User::ROLE_ADMIN;
    }
}
