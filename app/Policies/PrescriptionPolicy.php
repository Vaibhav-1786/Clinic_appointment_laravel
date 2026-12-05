<?php

namespace App\Policies;

use App\Models\Prescription;
use App\Models\User;
use App\Services\Appointments\ReceptionistScope;
use App\Services\Clinics\FrontDesk;

/**
 * Prescriptions.
 *  patient       own FINALIZED/CANCELLED prescriptions (never a doctor's draft)
 *  doctor        their own prescriptions (drafts included); edits only while draft; cancel only their own finalized ones
 *  receptionist  finalized/cancelled prescriptions of the logged-in clinic, within their doctor scope (printing/dispensing desk)
 *  admin         no access (administrative role: no clinical content)
 */
class PrescriptionPolicy
{
    public function __construct(private readonly ReceptionistScope $scope, private readonly FrontDesk $desk) {}

    public function view(User $user, Prescription $rx): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return match ($user->role) {
            User::ROLE_PATIENT => $rx->status !== Prescription::STATUS_DRAFT && $user->patient && (int) $rx->patient_id === (int) $user->patient->id,
            User::ROLE_DOCTOR => $this->ownsAsDoctor($user, $rx),
            User::ROLE_RECEPTIONIST => $rx->status !== Prescription::STATUS_DRAFT && $this->receptionistManages($user, $rx),
            default => false,
        };
    }

    public function edit(User $user, Prescription $rx): bool
    {
        return $rx->status === Prescription::STATUS_DRAFT && $this->ownsAsDoctor($user, $rx);
    }

    public function cancel(User $user, Prescription $rx): bool
    {
        return $rx->status === Prescription::STATUS_FINALIZED && $this->ownsAsDoctor($user, $rx);
    }

    private function ownsAsDoctor(User $user, Prescription $rx): bool
    {
        return $user->is_active && $user->role === User::ROLE_DOCTOR && $user->doctor
            && (int) $rx->doctor_id === (int) $user->doctor->id && $this->sessionClinic() === (int) $rx->clinic_id;
    }

    private function receptionistManages(User $user, Prescription $rx): bool
    {
        $rec = $this->desk->actor($user);

        return $rec && $this->sessionClinic() === (int) $rx->clinic_id && $this->scope->canManageDoctor($rec, (int) $rx->clinic_id, (int) $rx->doctor_id);
    }

    private function sessionClinic(): ?int
    {
        $c = request()->hasSession() ? request()->session()->get('auth.clinic_id') : null;

        return $c !== null ? (int) $c : null;
    }
}
