<?php

namespace App\Policies;

use App\Models\Diagnosis;
use App\Models\User;

/** Diagnoses: the patient (own) and the doctor who recorded them. Receptionists and admins: no access. */
class DiagnosisPolicy
{
    public function view(User $user, Diagnosis $d): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return match ($user->role) {
            User::ROLE_PATIENT => $user->patient && (int) $d->patient_id === (int) $user->patient->id,
            User::ROLE_DOCTOR => $user->doctor && (int) $d->doctor_id === (int) $user->doctor->id,
            default => false,
        };
    }

    public function manage(User $user, Diagnosis $d): bool
    {
        return $user->is_active && $user->role === User::ROLE_DOCTOR && $user->doctor && (int) $d->doctor_id === (int) $user->doctor->id;
    }
}
