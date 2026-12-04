<?php

namespace App\Http\Requests\Queue;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WalkInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return app(\App\Services\Clinics\FrontDesk::class)->isDeskStaff($this->user());
    }

    public function rules(): array
    {
        return [
            'patient_id' => ['nullable', 'integer', 'min:1'],
            'walk_in_name' => ['nullable', 'string', 'max:150'],
            'walk_in_phone' => ['nullable', 'string', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'doctor_id' => ['required', 'integer', 'min:1'],
            'visit_reason' => ['nullable', 'string', 'max:255'],
            'priority' => ['nullable', Rule::in(array_keys((array) config('clinicconnect.opd.priorities')))],
            'slot_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'],
            'allow_unbooked' => ['nullable', 'boolean'],
            'confirm_new_person' => ['nullable', 'boolean'],
        ];
    }
}
