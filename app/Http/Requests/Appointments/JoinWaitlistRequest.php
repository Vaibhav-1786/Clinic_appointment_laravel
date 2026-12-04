<?php

namespace App\Http\Requests\Appointments;

use Illuminate\Validation\Rule;

class JoinWaitlistRequest extends BaseAppointmentRequest
{
    public function rules(): array
    {
        return [
            'clinic_id' => ['required', 'integer', Rule::exists('clinics', 'id')],
            'doctor_id' => ['required', 'integer', Rule::exists('doctors', 'id')],
            'preferred_date' => ['required', 'date_format:Y-m-d'],
            'preferred_time_start' => self::TIME,
            'preferred_time_end' => self::TIME,
            'reason' => ['nullable', 'string', 'max:500'],
            'appointment_type' => ['nullable', 'string', 'max:50'],
            'family_member_id' => ['nullable', 'integer'],
        ];
    }
}
