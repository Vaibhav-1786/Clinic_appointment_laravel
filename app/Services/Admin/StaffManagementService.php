<?php

namespace App\Services\Admin;

use App\Models\Doctor;
use App\Models\Receptionist;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PermissionService;
use Illuminate\Validation\ValidationException;

/**
 * Staff management and granular permissions (Phase 7). Extends the EXISTING
 * four-role architecture and the existing permissions tables — no second
 * authorization system. Admins are platform-wide in this application, so
 * "clinic isolation" here means a receptionist/doctor/staff member is scoped
 * to their own clinic, not that admins are partitioned by clinic.
 */
class StaffManagementService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PermissionService $permissions,
    ) {}

    public function setReceptionistActive(Receptionist $receptionist, bool $active, User $admin): Receptionist
    {
        $receptionist->update(['is_active' => $active]);
        $this->audit->log($admin->id, 'admin', $active ? 'RECEPTIONIST_ACTIVATED' : 'RECEPTIONIST_DEACTIVATED', "receptionist=#{$receptionist->id}", $receptionist->clinic_id);

        return $receptionist->fresh();
    }

    public function setDoctorActive(Doctor $doctor, bool $active, User $admin): Doctor
    {
        $doctor->update(['is_active' => $active]);
        $this->audit->log($admin->id, 'admin', $active ? 'DOCTOR_ACTIVATED' : 'DOCTOR_DEACTIVATED', "doctor=#{$doctor->id}");

        return $doctor->fresh();
    }

    public function setStaffMemberActive(StaffMember $staff, bool $active, User $admin): StaffMember
    {
        $staff->update(['is_active' => $active]);
        $this->audit->log($admin->id, 'admin', $active ? 'STAFF_MEMBER_ACTIVATED' : 'STAFF_MEMBER_DEACTIVATED', "staff_member=#{$staff->id}", $staff->clinic_id);

        return $staff->fresh();
    }

    /**
     * Grants or revokes one permission for a target user. Only an admin with
     * `staff.permissions.manage` may call this (enforced by the policy), and
     * an admin may never modify their own overrides — the canonical
     * privilege-escalation guard for this feature.
     */
    public function setPermission(User $actor, User $target, string $permissionKey, ?bool $granted): void
    {
        if ($actor->id === $target->id) {
            throw ValidationException::withMessages(['target' => 'You cannot change your own permissions.']);
        }
        if ($target->role !== User::ROLE_RECEPTIONIST && $target->role !== User::ROLE_DOCTOR) {
            throw ValidationException::withMessages(['target' => 'Granular permission overrides apply to clinic staff (doctor/receptionist) accounts only.']);
        }

        $this->permissions->setOverride($actor, $target, $permissionKey, $granted);
        $this->audit->log($actor->id, 'admin', 'STAFF_PERMISSION_CHANGED', "target_user=#{$target->id} key={$permissionKey} granted=".var_export($granted, true));
    }
}
