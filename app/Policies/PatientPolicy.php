<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;

/**
 * Who may view a patient's record. Rules are taken from the original patient_360._can_access():
 *  - patient:      only their own record
 *  - admin:        any record
 *  - doctor:       patients they have (or had) an appointment with
 *  - receptionist: patients with an appointment at the receptionist's (session) clinic
 * Everything else is denied.
 */
class PatientPolicy
{
    public function view(User $user, Patient $patient): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return match ($user->role) {
            User::ROLE_ADMIN => true,
            User::ROLE_PATIENT => (int) $patient->user_id === (int) $user->id,
            User::ROLE_DOCTOR => $this->doctorTreated($user, $patient),
            User::ROLE_RECEPTIONIST => app(\App\Services\Clinics\FrontDesk::class)->isDeskStaff($user) && $this->clinicHasPatient($patient),
            default => false,
        };
    }

    /**
     * Clinical history (diagnoses, prescriptions, notes): the patient, or a doctor who has treated them.
     * Receptionists and admins are deliberately NOT included (no clinical content for administrative roles).
     */
    public function viewClinical(User $user, Patient $patient): bool
    {
        return $user->is_active && match ($user->role) {
            User::ROLE_PATIENT => (int) $patient->user_id === (int) $user->id,
            User::ROLE_DOCTOR => $this->doctorTreated($user, $patient),
            default => false,
        };
    }

    /** Vitals are also needed at the front desk, so receptionists of a clinic the patient has visited may read them. */
    public function viewVitals(User $user, Patient $patient): bool
    {
        return $this->viewClinical($user, $patient)
            || ($user->is_active && $user->role === User::ROLE_RECEPTIONIST && app(\App\Services\Clinics\FrontDesk::class)->isDeskStaff($user) && $this->clinicHasPatient($patient));
    }

    /** Self-reported vitals: the patient themself only. */
    public function recordOwnVitals(User $user, Patient $patient): bool
    {
        return $this->update($user, $patient);
    }

    /** Editing a profile: the owner only. Nobody else (not even staff or admin) edits a patient's personal data through this path. */
    public function update(User $user, Patient $patient): bool
    {
        return $user->is_active && $user->role === User::ROLE_PATIENT && (int) $patient->user_id === (int) $user->id;
    }

    private function doctorTreated(User $user, Patient $patient): bool
    {
        $doctorId = $user->doctor?->id;

        return $doctorId !== null
            && Appointment::query()->where('doctor_id', $doctorId)->where('patient_id', $patient->id)->exists();
    }

    private function clinicHasPatient(Patient $patient): bool
    {
        $clinicId = request()->hasSession() ? request()->session()->get('auth.clinic_id') : null;

        return $clinicId !== null
            && Appointment::query()->where('clinic_id', $clinicId)->where('patient_id', $patient->id)->exists();
    }
}
