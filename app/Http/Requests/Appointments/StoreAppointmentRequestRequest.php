<?php

namespace App\Http\Requests\Appointments;

use Illuminate\Validation\Rule;

class StoreAppointmentRequestRequest extends BaseAppointmentRequest
{
    public function rules(): array
    {
        return [
            'clinic_id' => ['required', 'integer', Rule::exists('clinics', 'id')],
            'doctor_id' => ['required', 'integer', Rule::exists('doctors', 'id')],
            'requested_date' => ['required', 'date_format:Y-m-d'],
            'requested_time' => self::TIME,
            'reason' => ['nullable', 'string', 'max:1000'],
            'consultation_mode' => ['nullable', Rule::in(['IN_PERSON', 'ONLINE'])],
            'family_member_id' => ['nullable', 'integer'],
        ];
    }

    public function attributes(): array
    {
        return ['requested_date' => 'date', 'requested_time' => 'time', 'clinic_id' => 'clinic', 'doctor_id' => 'doctor'];
    }
}
