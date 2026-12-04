<?php

namespace App\Http\Requests\Appointments;

/** Cancel / reject: optional free-text reason. */
class ReasonRequest extends BaseAppointmentRequest
{
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:255']];
    }
}
