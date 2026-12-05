<?php

namespace App\Services\Clinical;

use App\Models\Appointment;

/** Which appointment states accept which clinical entries. One place, used by policies and services. */
final class ClinicalRules
{
    /** Doctor may record/edit diagnoses, prescription drafts and consultation notes only while the patient is actually being seen. */
    public const EDITABLE = ['CHECKED_IN', 'IN_CONSULTATION'];

    /** Vitals are normally taken at the front desk, so they may also be recorded before check-in is completed. */
    public const VITALS_OPEN = ['CONFIRMED', 'CHECKED_IN', 'IN_CONSULTATION'];

    public static function editable(Appointment $a): bool
    {
        return in_array($a->status, self::EDITABLE, true);
    }

    public static function vitalsOpen(Appointment $a): bool
    {
        return in_array($a->status, self::VITALS_OPEN, true);
    }
}
