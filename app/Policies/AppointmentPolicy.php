<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\Receptionist;
use App\Models\User;
use App\Services\Appointments\ReceptionistScope;
use App\Services\Clinics\FrontDesk;

/**
 * Appointment access.
 *  patient      own appointments only (patient_id); family bookings belong to the account holder
 *  doctor       own appointments at the clinic they logged in to
 *  receptionist appointments of the logged-in clinic, limited to the doctors in their access scope
 *  admin        no appointment access in the original application's routes -> denied here too
 */
class AppointmentPolicy
{
    public function __construct(private readonly ReceptionistScope $scope, private readonly FrontDesk $desk) {}

    public function view(User $user, Appointment $a): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return match ($user->role) {
            User::ROLE_PATIENT => $user->patient && (int) $a->patient_id === (int) $user->patient->id,
            User::ROLE_DOCTOR => $user->doctor && (int) $a->doctor_id === (int) $user->doctor->id && $this->sessionClinic() === (int) $a->clinic_id,
            User::ROLE_RECEPTIONIST => $this->receptionistManages($user, $a),
            default => false,
        };
    }

    /** Patients: only CONFIRMED (checked by the service as well). Staff: any viewable appointment. */
    public function cancel(User $user, Appointment $a): bool
    {
        return $this->view($user, $a);
    }

    public function reschedule(User $user, Appointment $a): bool
    {
        // A doctor who runs the front desk of a doctor-managed clinic may reschedule their own appointments like a receptionist would.
        return (in_array($user->role, [User::ROLE_PATIENT, User::ROLE_RECEPTIONIST], true) || $this->desk->isDeskDoctor($user)) && $this->view($user, $a);
    }

    public function changeStatus(User $user, Appointment $a): bool
    {
        return in_array($user->role, [User::ROLE_DOCTOR, User::ROLE_RECEPTIONIST], true) && $this->view($user, $a);
    }

    /** Clinical work on an appointment (diagnoses, prescription, notes): only its own doctor, in the clinic they logged in to. */
    public function clinical(User $user, Appointment $a): bool
    {
        return $user->role === User::ROLE_DOCTOR && $this->view($user, $a);
    }

    /** Vitals: the appointment's doctor, or a receptionist who manages that doctor at the logged-in clinic. */
    public function recordVitals(User $user, Appointment $a): bool
    {
        return in_array($user->role, [User::ROLE_DOCTOR, User::ROLE_RECEPTIONIST], true) && $this->view($user, $a);
    }

    private function receptionistManages(User $user, Appointment $a): bool
    {
        $rec = $this->desk->actor($user);

        return $rec instanceof Receptionist
            && $this->sessionClinic() === (int) $a->clinic_id
            && $this->scope->canManageDoctor($rec, (int) $a->clinic_id, (int) $a->doctor_id);
    }

    private function sessionClinic(): ?int
    {
        $c = request()->hasSession() ? request()->session()->get('auth.clinic_id') : null;

        return $c !== null ? (int) $c : null;
    }
}
