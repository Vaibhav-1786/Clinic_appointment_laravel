<?php

namespace App\Policies;

use App\Models\AppointmentReminder;
use App\Models\Receptionist;
use App\Models\User;
use App\Services\Appointments\ReceptionistScope;
use App\Services\Clinics\FrontDesk;

/** Reminder tasks: a receptionist manages those of the logged-in clinic and of doctors in their scope; doctors may view their own patients'. */
class AppointmentReminderPolicy
{
    public function __construct(private readonly ReceptionistScope $scope, private readonly FrontDesk $desk) {}

    public function view(User $user, AppointmentReminder $r): bool
    {
        if (! $user->is_active) {
            return false;
        }
        $appt = $r->appointment()->first(['id', 'doctor_id', 'clinic_id']);
        if (! $appt) {
            return false;
        }

        return match ($user->role) {
            User::ROLE_RECEPTIONIST => ($rec = $this->desk->actor($user)) instanceof Receptionist && $this->sessionClinic() === (int) $appt->clinic_id && $this->scope->canManageDoctor($rec, (int) $appt->clinic_id, (int) $appt->doctor_id),
            User::ROLE_DOCTOR => $user->doctor && (int) $appt->doctor_id === (int) $user->doctor->id && $this->sessionClinic() === (int) $appt->clinic_id,
            default => false,
        };
    }

    public function manage(User $user, AppointmentReminder $r): bool
    {
        return ($user->role === User::ROLE_RECEPTIONIST || $this->desk->isDeskDoctor($user)) && $this->view($user, $r);
    }

    private function sessionClinic(): ?int
    {
        $c = request()->hasSession() ? request()->session()->get('auth.clinic_id') : null;

        return $c !== null ? (int) $c : null;
    }
}
