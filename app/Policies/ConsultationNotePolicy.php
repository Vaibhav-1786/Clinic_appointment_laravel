<?php

namespace App\Policies;

use App\Models\ConsultationNote;
use App\Models\User;

/** Consultation notes are the author-doctor's working record (as in the original: doctor-only). Patients, receptionists and admins: no access. */
class ConsultationNotePolicy
{
    public function view(User $user, ConsultationNote $n): bool
    {
        return $this->author($user, $n);
    }

    public function manage(User $user, ConsultationNote $n): bool
    {
        return $this->author($user, $n);
    }

    private function author(User $user, ConsultationNote $n): bool
    {
        return $user->is_active && $user->role === User::ROLE_DOCTOR && $user->doctor && (int) $n->doctor_id === (int) $user->doctor->id;
    }
}
