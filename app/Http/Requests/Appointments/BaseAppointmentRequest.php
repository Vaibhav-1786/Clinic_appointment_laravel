<?php

namespace App\Http\Requests\Appointments;

use Illuminate\Foundation\Http\FormRequest;

/** Shared bits for the appointment forms. Authorization is done by policies, not here. */
abstract class BaseAppointmentRequest extends FormRequest
{
    protected const TIME = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function messages(): array
    {
        return [
            'date_format' => 'Please enter a valid date.',
            'regex' => 'Please enter a valid time (HH:MM).',
            'required' => 'The :attribute field is required.',
            'exists' => 'The selected :attribute is not valid.',
        ];
    }
}
