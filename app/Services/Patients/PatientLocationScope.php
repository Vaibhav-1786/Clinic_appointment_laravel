<?php

namespace App\Services\Patients;

use App\Models\City;
use App\Models\Clinic;
use App\Models\Patient;
use App\Services\Appointments\BookingException;

/**
 * The patient's saved city (patients.city_id, set at registration and editable in the profile) is their DEFAULT LOCATION SCOPE.
 * Every patient-facing clinic list / selection asks this class which city to use and whether a clinic is inside it, so the rule
 * lives in exactly one place and is enforced on the server (never only in JavaScript).
 *
 * A stored city counts only when it still exists and agrees with the stored state (a legacy / tampered row where the two
 * disagree is treated as "no city", never as "every city").
 */
class PatientLocationScope
{
    public const MESSAGE_NO_CITY = 'Please complete your location (state and city) in your profile to see clinics and hospitals near you.';

    /** The validated city of this patient, or null when none is saved (or the saved one is inconsistent). */
    public function city(?Patient $patient): ?City
    {
        if ($patient === null || empty($patient->city_id)) {
            return null;
        }
        $city = City::query()->with('state:id,name')->find((int) $patient->city_id);
        if ($city === null) {
            return null;
        }
        if (! empty($patient->state_id) && (int) $patient->state_id !== (int) $city->state_id) {
            return null;
        }

        return $city;
    }

    public function cityId(?Patient $patient): ?int
    {
        return $this->city($patient)?->id;
    }

    public function hasCity(?Patient $patient): bool
    {
        return $this->cityId($patient) !== null;
    }

    /** True only for an active, approved clinic located in the patient's city. */
    public function clinicAllowed(?Patient $patient, int $clinicId): bool
    {
        $cityId = $this->cityId($patient);

        return $cityId !== null && Clinic::query()->whereKey($clinicId)->where('city_id', $cityId)
            ->where('status', 'active')->where('approval_status', 'APPROVED')->exists();
    }

    /** @throws BookingException when the patient has no city, or the clinic is outside it */
    public function assertClinicAllowed(?Patient $patient, int $clinicId): void
    {
        if (! $this->hasCity($patient)) {
            throw new BookingException(self::MESSAGE_NO_CITY, BookingException::INVALID);
        }
        if (! $this->clinicAllowed($patient, $clinicId)) {
            throw new BookingException('That clinic is not available in your city. Please choose a clinic from your city.', BookingException::INVALID);
        }
    }
}
