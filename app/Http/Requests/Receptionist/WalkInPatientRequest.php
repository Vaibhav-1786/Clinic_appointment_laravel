<?php

namespace App\Http\Requests\Receptionist;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WalkInPatientRequest extends FormRequest
{
    protected $errorBag = 'walkin';

    public function authorize(): bool
    {
        return app(\App\Services\Clinics\FrontDesk::class)->isDeskStaff($this->user());
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['required', 'string', 'email:rfc', 'max:150'],
            'mobile' => ['required', 'string', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'dob' => ['nullable', 'date_format:Y-m-d', 'before:tomorrow', 'after:1900-01-01'],
            'gender' => ['nullable', Rule::in(['Male', 'Female', 'Other'])],
            'address' => ['nullable', 'string', 'max:500'],
            'confirm_new_person' => ['nullable', 'boolean'],
        ];
    }
}
