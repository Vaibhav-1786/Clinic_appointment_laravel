<?php

namespace App\Http\Requests\Appointments;

class StoreWindowRequest extends BaseAppointmentRequest
{
    protected $errorBag = 'window';

    public function rules(): array
    {
        return [
            'clinic_id' => ['required', 'integer'],
            'day_of_week' => ['required', 'integer', 'between:0,6'],
            'start_time' => self::TIME,
            'end_time' => array_merge(self::TIME, ['after:start_time']),
        ];
    }

    public function messages(): array
    {
        return parent::messages() + ['end_time.after' => 'The end time must be after the start time.'];
    }
}
