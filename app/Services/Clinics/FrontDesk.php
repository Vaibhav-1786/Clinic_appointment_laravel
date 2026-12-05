<?php

namespace App\Services\Clinics;

use App\Models\DoctorDeskActor;
use App\Models\Receptionist;
use App\Models\User;

/**
 * "Who is sitting at this clinic's front desk?" for the signed-in user, decided only from server-side state:
 *
 *  - receptionist at a clinic that uses receptionists  -> their real Receptionist row (workflow unchanged)
 *  - receptionist at a doctor-managed clinic            -> null (no desk access; their records stay untouched)
 *  - doctor at a doctor-managed clinic they belong to   -> an in-memory DoctorDeskActor scoped to that doctor
 *  - anyone else / doctor at a receptionist clinic      -> null
 *
 * The clinic is the session clinic written at login (never request input).
 */
class FrontDesk
{
    public function __construct(private readonly ClinicWorkflow $workflow) {}

    public function sessionClinicId(): ?int
    {
        $c = request()->hasSession() ? request()->session()->get('auth.clinic_id') : null;

        return $c !== null ? (int) $c : null;
    }

    public function actor(?User $user, ?int $clinicId = null): ?Receptionist
    {
        if (! $user || ! $user->is_active) {
            return null;
        }
        $clinicId ??= $this->sessionClinicId();

        if ($user->role === User::ROLE_RECEPTIONIST) {
            $rec = $user->receptionist;

            return $rec instanceof Receptionist && ! $this->workflow->isDoctorManaged($clinicId) ? $rec : null;
        }
        if ($user->role === User::ROLE_DOCTOR && $clinicId !== null && $this->workflow->isDoctorManaged($clinicId)) {
            $doctor = $user->doctor;

            return $doctor && $this->workflow->doctorBelongs((int) $doctor->id, $clinicId)
                ? DoctorDeskActor::forDoctor((int) $doctor->id, $clinicId, (int) $user->id) : null;
        }

        return null;
    }

    /** A doctor currently doing the front-desk work of a doctor-managed clinic. */
    public function isDeskDoctor(?User $user): bool
    {
        return $user !== null && $user->role === User::ROLE_DOCTOR && $this->actor($user) instanceof DoctorDeskActor;
    }

    /** Receptionist (at a clinic that uses them) or desk doctor. */
    public function isDeskStaff(?User $user): bool
    {
        return $this->actor($user) !== null;
    }

    public function workflow(): ClinicWorkflow
    {
        return $this->workflow;
    }
}
