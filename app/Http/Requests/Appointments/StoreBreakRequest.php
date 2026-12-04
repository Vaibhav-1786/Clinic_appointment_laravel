<?php

namespace App\Http\Requests\Appointments;

class StoreBreakRequest extends BaseAppointmentRequest
{
    protected $errorBag = 'break';

    public function rules(): array
    {
        return [
            'clinic_id' => ['required', 'integer'],
            'day_of_week' => ['required', 'integer', 'between:0,6'],
            'start_time' => self::TIME,
            'end_time' => array_merge(self::TIME, ['after:start_time']),
            'label' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + ['end_time.after' => 'The end time must be after the start time.'];
    }
}
