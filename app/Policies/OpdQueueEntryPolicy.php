<?php

namespace App\Policies;

use App\Models\OpdQueueEntry;
use App\Models\Receptionist;
use App\Models\User;
use App\Services\Appointments\ReceptionistScope;
use App\Services\Clinics\FrontDesk;

/**
 * OPD queue access (Milestone 8).
 *  patient       only their OWN token (view)
 *  doctor        tokens of their own queue at the clinic they logged in to
 *  receptionist  tokens of the logged-in clinic, for doctors inside their access scope
 *  admin         no queue access (same as appointments)
 * The clinic always comes from the server-side session, never from the request.
 */
class OpdQueueEntryPolicy
{
    public function __construct(private readonly ReceptionistScope $scope, private readonly FrontDesk $desk) {}

    public function view(User $user, OpdQueueEntry $e): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return match ($user->role) {
            User::ROLE_PATIENT => $user->patient && $e->patient_id !== null && (int) $e->patient_id === (int) $user->patient->id,
            User::ROLE_DOCTOR => $user->doctor && (int) $e->doctor_id === (int) $user->doctor->id && $this->sessionClinic() === (int) $e->clinic_id,
            User::ROLE_RECEPTIONIST => ($rec = $this->desk->actor($user)) instanceof Receptionist && $this->sessionClinic() === (int) $e->clinic_id
                && $this->scope->canManageDoctor($rec, (int) $e->clinic_id, (int) $e->doctor_id),
            default => false,
        };
    }

    /** Staff only; which transitions each role may perform is enforced by OpdQueueService::ROLE_TRANSITIONS. */
    public function manage(User $user, OpdQueueEntry $e): bool
    {
        return in_array($user->role, [User::ROLE_DOCTOR, User::ROLE_RECEPTIONIST], true) && $this->view($user, $e);
    }

    private function sessionClinic(): ?int
    {
        $c = request()->hasSession() ? request()->session()->get('auth.clinic_id') : null;

        return $c !== null ? (int) $c : null;
    }
}
