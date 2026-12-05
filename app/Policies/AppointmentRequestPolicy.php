<?php

namespace App\Policies;

use App\Models\AppointmentRequest;
use App\Models\User;
use App\Services\Appointments\ReceptionistScope;
use App\Services\Clinics\FrontDesk;

class AppointmentRequestPolicy
{
    public function __construct(private readonly ReceptionistScope $scope, private readonly FrontDesk $desk) {}

    public function view(User $user, AppointmentRequest $r): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return match ($user->role) {
            User::ROLE_PATIENT => $user->patient && (int) $r->patient_id === (int) $user->patient->id,
            User::ROLE_RECEPTIONIST => $this->manages($user, $r),
            User::ROLE_DOCTOR => $this->desk->isDeskDoctor($user) && $this->manages($user, $r),
            default => false,
        };
    }

    public function cancel(User $user, AppointmentRequest $r): bool
    {
        return $this->view($user, $r);
    }

    /** approve / reject / reschedule: receptionists of the request's clinic, within their doctor scope. */
    public function manage(User $user, AppointmentRequest $r): bool
    {
        return $user->is_active && ($user->role === User::ROLE_RECEPTIONIST || $this->desk->isDeskDoctor($user)) && $this->manages($user, $r);
    }

    private function manages(User $user, AppointmentRequest $r): bool
    {
        $clinic = request()->hasSession() ? request()->session()->get('auth.clinic_id') : null;
        $rec = $this->desk->actor($user);

        return $rec && $clinic !== null && (int) $clinic === (int) $r->clinic_id
            && $this->scope->canManageDoctor($rec, (int) $r->clinic_id, (int) $r->doctor_id);
    }
}
