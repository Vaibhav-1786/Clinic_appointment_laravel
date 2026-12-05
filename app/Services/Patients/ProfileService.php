<?php

namespace App\Services\Patients;

use App\Models\Patient;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Patient self-service profile. Editable fields are exactly the original's list
 * (full_name, dob, gender, address, state/city, free-text area_name, blood_group, allergies, emergency_contact + phone).
 * Email, role, patient_code, user_id and account flags are NOT editable here (the original had no email change).
 * Fields that are absent from the input are left untouched; fields sent empty are cleared (optional ones only).
 */
class ProfileService
{
    public const PATIENT_FIELDS = ['full_name', 'dob', 'gender', 'address', 'state_id', 'city_id', 'area_name', 'blood_group', 'allergies', 'emergency_contact'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function update(Patient $patient, User $user, array $input): Patient
    {
        DB::transaction(function () use ($patient, $user, $input) {
            $changed = [];
            foreach (self::PATIENT_FIELDS as $field) {
                if (array_key_exists($field, $input) && $patient->{$field} != $input[$field]) {
                    $patient->{$field} = $input[$field];
                    $changed[] = $field;
                }
            }
            // A legacy Area id belongs to ONE city (and so to one state): if either changes, the old id must not survive.
            if ((in_array('city_id', $changed, true) || in_array('state_id', $changed, true)) && $patient->area_id !== null) {
                $patient->area_id = null;
            }
            // Moving to another state must never leave a stale child location behind.
            if (array_key_exists('state_id', $input) && ! array_key_exists('city_id', $input) && in_array('state_id', $changed, true)) {
                $patient->city_id = null;
                $patient->area_id = null;
            }
            if ($patient->isDirty()) {
                $patient->save();
            }
            if (array_key_exists('phone', $input) && $user->phone !== $input['phone']) {
                $user->phone = $input['phone'];
                $user->save();
                $changed[] = 'phone';
            }
            // Field NAMES only: never values (they may be medical or personal data).
            $this->audit->log($user->id, 'patient', 'PROFILE_UPDATED', $changed ? implode(',', $changed) : 'no changes');
        });

        return $patient->refresh();
    }
}
