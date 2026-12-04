<?php

namespace App\Models;

/**
 * NOT a database row. The "front desk" identity of a doctor who works in a doctor-managed clinic
 * (clinics.requires_receptionist = false).
 *
 * Every receptionist service / controller / policy takes a Receptionist and asks ReceptionistScope what it may manage.
 * Handing those code paths this in-memory subclass lets the doctor reuse them unchanged (no duplicated business logic):
 *   - clinic_id   = the doctor's server-side session clinic
 *   - id          = null, so receptionist_id columns written by the booking services stay NULL (the doctor is recorded as the actor user)
 *   - scope       = ONLY this doctor (ReceptionistScope special-cases this class), never other doctors of the clinic
 *
 * It is never saved; save()/delete() are refused to make that impossible by accident.
 */
class DoctorDeskActor extends Receptionist
{
    public int $deskDoctorId;

    public static function forDoctor(int $doctorId, int $clinicId, ?int $userId = null): self
    {
        $a = new self;
        $a->deskDoctorId = $doctorId;
        $a->setRawAttributes([
            'id' => null, 'user_id' => $userId, 'clinic_id' => $clinicId, 'access_type' => 'SPECIFIC',
            'full_name' => 'Doctor desk', 'is_active' => 1,
        ]);

        return $a;
    }

    public function save(array $options = []): bool
    {
        throw new \LogicException('DoctorDeskActor is an in-memory identity and is never persisted.');
    }

    public function delete(): ?bool
    {
        throw new \LogicException('DoctorDeskActor is an in-memory identity and is never persisted.');
    }
}
