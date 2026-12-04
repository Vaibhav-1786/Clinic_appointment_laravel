<?php

namespace App\Http\Requests\Appointments;

class RescheduleAppointmentRequest extends BaseAppointmentRequest
{
    public function rules(): array
    {
        return [
            'new_date' => ['required', 'date_format:Y-m-d'],
            'new_time' => self::TIME,
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['new_date' => 'new date', 'new_time' => 'new time'];
    }
}
