<?php

namespace App\Http\Requests\Appointments;

class StoreHolidayRequest extends BaseAppointmentRequest
{
    public function rules(): array
    {
        return [
            'holiday_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
