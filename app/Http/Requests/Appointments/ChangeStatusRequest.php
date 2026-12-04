<?php

namespace App\Http\Requests\Appointments;

use Illuminate\Validation\Rule;

class ChangeStatusRequest extends BaseAppointmentRequest
{
    public function rules(): array
    {
        return ['status' => ['required', Rule::in(['CHECKED_IN', 'IN_CONSULTATION', 'COMPLETED', 'CANCELLED', 'NO_SHOW'])]];
    }
}
