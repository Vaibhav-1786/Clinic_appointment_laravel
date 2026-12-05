<?php

namespace App\Policies;

use App\Models\InsuranceProfile;
use App\Models\Patient;
use App\Models\User;

/**
 * Insurance details are sensitive.
 *  patient       full control of their own profiles (patient_id), including family-member policies they hold.
 *  receptionist  read-only, masked, only for patients with an appointment at the logged-in clinic (PatientPolicy).
 *  doctor / admin  no access to policy details.
 */
class InsuranceProfilePolicy
{
    public function manage(User $user, InsuranceProfile $p): bool
    {
        return $user->is_active && $user->role === User::ROLE_PATIENT && $user->patient && (int) $p->patient_id === (int) $user->patient->id;
    }

    /** Read-only staff view of a patient's policies (masked in the view). */
    public function viewForPatient(User $user, Patient $patient): bool
    {
        return $user->is_active && ($user->role === User::ROLE_RECEPTIONIST || app(\App\Services\Clinics\FrontDesk::class)->isDeskDoctor($user)) && $user->can('view', $patient);
    }
}
