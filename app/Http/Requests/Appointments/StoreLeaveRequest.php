<?php

namespace App\Http\Requests\Appointments;

class StoreLeaveRequest extends BaseAppointmentRequest
{
    protected $errorBag = 'leave';

    public function rules(): array
    {
        return [
            'from_date' => ['required', 'date_format:Y-m-d'],
            'to_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + ['to_date.after_or_equal' => 'The last day must not be before the first day.'];
    }
}
