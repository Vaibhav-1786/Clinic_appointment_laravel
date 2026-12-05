<?php

namespace App\Policies;

use App\Models\DoctorDocument;
use App\Models\User;

/**
 * Document access (Phase 5 security requirement: authorization on every
 * download, ownership checks). Admin: full access (verification requires it).
 * Doctor: may only view/download their OWN documents — never another
 * doctor's, even by guessing the id (IDOR).
 */
class DoctorDocumentPolicy
{
    public function view(User $user, DoctorDocument $document): bool
    {
        if (! $user->is_active) {
            return false;
        }
        if ($user->role === User::ROLE_ADMIN) {
            return true;
        }
        if ($user->role === User::ROLE_DOCTOR) {
            return $user->doctor && (int) $document->doctor_id === (int) $user->doctor->id;
        }

        return false;
    }

    public function download(User $user, DoctorDocument $document): bool
    {
        return $this->view($user, $document);
    }

    public function verify(User $user, DoctorDocument $document): bool
    {
        return $user->is_active && $user->role === User::ROLE_ADMIN;
    }
}
