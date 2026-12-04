<?php

namespace App\Http\Requests\Appointments;

use Illuminate\Validation\Rule;

class UpdateDurationRequest extends BaseAppointmentRequest
{
    public function rules(): array
    {
        return ['duration' => ['required', 'integer', Rule::in(config('clinicconnect.appointments.duration_choices'))]];
    }
}
