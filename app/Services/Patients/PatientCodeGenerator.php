<?php

namespace App\Services\Patients;

use App\Models\Patient;

/** "PAT" + 6 digits, the original format, with a collision check (patient_code is UNIQUE in the database). */
class PatientCodeGenerator
{
    public function generate(): string
    {
        do {
            $code = 'PAT'.str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (Patient::query()->where('patient_code', $code)->exists());

        return $code;
    }
}
