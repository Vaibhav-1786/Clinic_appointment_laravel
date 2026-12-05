<?php

namespace App\Policies;

use App\Models\AppointmentWaitlistEntry;
use App\Models\User;
use App\Services\Appointments\ReceptionistScope;
use App\Services\Clinics\FrontDesk;

class AppointmentWaitlistEntryPolicy
{
    public function __construct(private readonly ReceptionistScope $scope, private readonly FrontDesk $desk) {}

    /** Patients: their own entries. Receptionists: entries of their clinic within their doctor scope. */
    public function view(User $user, AppointmentWaitlistEntry $e): bool
    {
        if (! $user->is_active) {
            return false;
        }
        if ($user->role === User::ROLE_PATIENT) {
            return $user->patient && (int) $e->patient_id === (int) $user->patient->id;
        }
        if ($user->role === User::ROLE_RECEPTIONIST || $this->desk->isDeskDoctor($user)) {
            $clinic = request()->hasSession() ? request()->session()->get('auth.clinic_id') : null;
            $rec = $this->desk->actor($user);

            return $rec && $clinic !== null && (int) $clinic === (int) $e->clinic_id && $this->scope->canManageDoctor($rec, (int) $e->clinic_id, (int) $e->doctor_id);
        }

        return false;
    }

    public function cancel(User $user, AppointmentWaitlistEntry $e): bool
    {
        return $user->role === User::ROLE_PATIENT && $this->view($user, $e);
    }

    public function claim(User $user, AppointmentWaitlistEntry $e): bool
    {
        return $user->role === User::ROLE_PATIENT && $this->view($user, $e);
    }

    public function notify(User $user, AppointmentWaitlistEntry $e): bool
    {
        return ($user->role === User::ROLE_RECEPTIONIST || $this->desk->isDeskDoctor($user)) && $this->view($user, $e);
    }
}
