<?php

namespace App\Policies;

use App\Models\FamilyMember;
use App\Models\User;

/** A family member belongs to exactly one patient account; only that account holder may see or change them. */
class FamilyMemberPolicy
{
    public function view(User $user, FamilyMember $m): bool
    {
        return $this->owns($user, $m);
    }

    public function update(User $user, FamilyMember $m): bool
    {
        return $this->owns($user, $m);
    }

    public function delete(User $user, FamilyMember $m): bool
    {
        return $this->owns($user, $m);
    }

    private function owns(User $user, FamilyMember $m): bool
    {
        return $user->is_active && $user->role === User::ROLE_PATIENT && $user->patient && (int) $m->patient_id === (int) $user->patient->id;
    }
}
