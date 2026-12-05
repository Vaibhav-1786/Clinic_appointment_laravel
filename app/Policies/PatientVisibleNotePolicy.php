<?php

namespace App\Policies;

use App\Models\PatientVisibleNote;
use App\Models\User;

/**
 * Patient-visible notes.
 *  - Author doctor: full access to their own notes (any status).
 *  - Patient (account holder): ONLY a PUBLISHED note recorded for their own account (their own or a family member they manage).
 *  - Receptionists, administrators, other doctors: no access.
 * The internal ConsultationNote is a different model with its own (doctor-only) policy and is never reachable from here.
 */
class PatientVisibleNotePolicy
{
    public function view(User $user, PatientVisibleNote $n): bool
    {
        return $this->author($user, $n) || $this->patientMayRead($user, $n);
    }

    public function manage(User $user, PatientVisibleNote $n): bool
    {
        return $this->author($user, $n);
    }

    private function author(User $user, PatientVisibleNote $n): bool
    {
        return $user->is_active && $user->role === User::ROLE_DOCTOR && $user->doctor && (int) $n->doctor_id === (int) $user->doctor->id;
    }

    private function patientMayRead(User $user, PatientVisibleNote $n): bool
    {
        return $user->is_active && $user->role === User::ROLE_PATIENT && $user->patient
            && (int) $n->patient_id === (int) $user->patient->id && $n->status === PatientVisibleNote::PUBLISHED;
    }
}
