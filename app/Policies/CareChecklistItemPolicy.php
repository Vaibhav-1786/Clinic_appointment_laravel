<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\CareChecklistItem;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Care checklist. Doctor (the appointment's own doctor): create, edit, change status, view history.
 * Receptionist: only ADMINISTRATIVE items of appointments she manages at the logged-in clinic (same scope as recording vitals) — status only.
 * Patients and administrators: no access.
 */
class CareChecklistItemPolicy
{
    public function view(User $user, CareChecklistItem $i): bool
    {
        return $this->doctorOwns($user, $i) || $this->receptionistMayHandle($user, $i);
    }

    public function updateStatus(User $user, CareChecklistItem $i): bool
    {
        return $this->view($user, $i);
    }

    public function edit(User $user, CareChecklistItem $i): bool
    {
        return $this->doctorOwns($user, $i);
    }

    private function doctorOwns(User $user, CareChecklistItem $i): bool
    {
        return $user->is_active && $user->role === User::ROLE_DOCTOR && $user->doctor && (int) $i->doctor_id === (int) $user->doctor->id;
    }

    private function receptionistMayHandle(User $user, CareChecklistItem $i): bool
    {
        if (! $user->is_active || $user->role !== User::ROLE_RECEPTIONIST || $i->category !== 'administrative') {
            return false;
        }
        $a = Appointment::query()->find($i->appointment_id);

        return $a !== null && Gate::forUser($user)->allows('recordVitals', $a);
    }
}
