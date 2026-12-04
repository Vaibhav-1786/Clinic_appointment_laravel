<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/** Doctor/receptionist login: personal ID + Clinic/Hospital ID + password (as in the original). */
class StaffLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'staff_id' => ['required', 'string', 'max:30'],
            'clinic_id' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['required' => 'The :attribute is required.'];
    }

    public function attributes(): array
    {
        return ['staff_id' => 'ID', 'clinic_id' => 'Clinic/Hospital ID'];
    }
}
