<?php

namespace App\Services\Appointments;

use App\Models\ClinicDoctor;
use App\Models\Doctor;
use App\Models\DoctorDeskActor;
use App\Models\Receptionist;
use App\Models\ReceptionistDepartmentAccess;
use App\Models\ReceptionistDoctorAccess;
use App\Services\Clinics\ClinicWorkflow;

/**
 * Receptionist -> doctor scope, ported from the original utils/doctor_access.py:
 *  ALL        every doctor of the receptionist's clinic
 *  DEPARTMENT only doctors whose `department` is assigned to the receptionist
 *  SPECIFIC   only doctors explicitly listed
 *  anything else fails CLOSED.
 * The doctor must first be an ACTIVE member of the clinic. Always enforced server-side.
 *
 * Doctor-managed clinics (clinics.requires_receptionist = false):
 *  - a real receptionist of that clinic manages NOBODY (fails closed; their records are kept, they just cannot act);
 *  - a DoctorDeskActor (a doctor doing the front-desk work) manages ONLY that doctor, only at the doctor's own clinic.
 */
class ReceptionistScope
{
    public function __construct(private readonly ClinicWorkflow $workflow) {}

    /** @return array<int>|null null = unrestricted within the clinic */
    public function allowedDoctorIds(Receptionist $rec): ?array
    {
        if ($rec instanceof DoctorDeskActor) {
            return $this->workflow->isDoctorManaged((int) $rec->clinic_id) ? [$rec->deskDoctorId] : [];
        }
        if ($this->workflow->isDoctorManaged((int) $rec->clinic_id)) {
            return [];
        }

        return match ($rec->access_type) {
            'ALL' => null,
            'SPECIFIC' => ReceptionistDoctorAccess::query()->where('receptionist_id', $rec->id)->pluck('doctor_id')->map(fn ($v) => (int) $v)->all(),
            'DEPARTMENT' => ($depts = ReceptionistDepartmentAccess::query()->where('receptionist_id', $rec->id)->pluck('department')->all()) === []
                ? []
                : Doctor::query()->whereIn('department', $depts)->pluck('id')->map(fn ($v) => (int) $v)->all(),
            default => [],
        };
    }

    public function canManageDoctor(Receptionist $rec, int $clinicId, int $doctorId): bool
    {
        if ((int) $rec->clinic_id !== $clinicId) {
            return false;
        }
        if ($rec instanceof DoctorDeskActor) {
            return $this->workflow->isDoctorManaged($clinicId) && $doctorId === $rec->deskDoctorId && $this->workflow->doctorBelongs($doctorId, $clinicId);
        }
        if ($this->workflow->isDoctorManaged($clinicId)) {
            return false;
        }
        if (! ClinicDoctor::query()->where('clinic_id', $clinicId)->where('doctor_id', $doctorId)->where('status', 'active')->exists()) {
            return false;
        }
        $allowed = $this->allowedDoctorIds($rec);

        return $allowed === null || in_array($doctorId, $allowed, true);
    }
}
