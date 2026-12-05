<?php

namespace Tests\Support;

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Receptionist;
use Carbon\CarbonImmutable;

/** Milestone 8 helpers. Monday 2030-01-14 is "today"; the doctor has a 09:00-12:00 window with 15-minute slots. */
class QueueFixtures
{
    public const TODAY = '2030-01-14';

    public static function now(string $time = '08:00'): CarbonImmutable
    {
        return CarbonImmutable::parse(self::TODAY.' '.$time, 'Asia/Kolkata');
    }

    /** @return array{clinic:Clinic,doctor:Doctor,patient:Patient,rec:Receptionist} */
    public static function world(): array
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();

        return ['clinic' => $clinic, 'doctor' => $doctor, 'patient' => $patient, 'rec' => Fixtures::receptionist($clinic, ['access_type' => 'ALL'])];
    }

    public static function appt(array $w, ?Patient $p = null, string $time = '09:00:00', string $date = self::TODAY, string $status = 'CONFIRMED', ?Doctor $d = null): Appointment
    {
        return Fixtures::appointment($p ?? $w['patient'], $d ?? $w['doctor'], $w['clinic'], $date, $time, $status);
    }
}
