<?php

namespace App\Services\Patients;

use App\Models\FamilyMember;
use App\Models\Patient;
use App\Models\User;
use App\Services\Appointments\BookingException;
use App\Services\AuditLogger;

/**
 * Family members belong to ONE patient account and are never separate logins. Rules from the original family.py:
 * fixed relationship / gender lists, members are only ever soft-deleted (is_active = 0) so historical appointments
 * keep their reference.
 */
class FamilyMemberService
{
    public const RELATIONSHIPS = ['Self', 'Child', 'Parent', 'Grandparent', 'Spouse', 'Sibling', 'Other'];
    public const GENDERS = ['Male', 'Female', 'Other'];
    public const FIELDS = ['full_name', 'dob', 'gender', 'relationship', 'mobile_number', 'address', 'blood_group', 'allergies', 'emergency_contact'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function create(Patient $patient, User $actor, array $data): FamilyMember
    {
        $member = new FamilyMember(array_intersect_key($data, array_flip(self::FIELDS)));
        $member->patient_id = $patient->id;               // ownership is set by the server, never taken from input
        $member->is_active = true;
        $member->full_name = trim($member->full_name);
        $member->save();
        $this->audit->log($actor->id, 'patient', 'FAMILY_MEMBER_ADDED', "Family member #{$member->id}");

        return $member->refresh();
    }

    public function update(FamilyMember $member, User $actor, array $data): FamilyMember
    {
        if (! $member->is_active) {
            throw new BookingException('A removed family member cannot be edited.', BookingException::CONFLICT);
        }
        $member->fill(array_intersect_key($data, array_flip(self::FIELDS)));
        if (isset($data['full_name'])) {
            $member->full_name = trim($data['full_name']);
        }
        $member->save();
        $this->audit->log($actor->id, 'patient', 'FAMILY_MEMBER_UPDATED', "Family member #{$member->id}");

        return $member->refresh();
    }

    /** Soft delete. Existing appointments, requests and plans keep pointing at the (now inactive) row. */
    public function deactivate(FamilyMember $member, User $actor): void
    {
        $affected = FamilyMember::query()->whereKey($member->id)->where('is_active', 1)->update(['is_active' => 0]);
        if ($affected !== 1) {
            throw new BookingException('This family member was already removed.', BookingException::CONFLICT);
        }
        $this->audit->log($actor->id, 'patient', 'FAMILY_MEMBER_DELETED', "Family member #{$member->id}");
    }
}
