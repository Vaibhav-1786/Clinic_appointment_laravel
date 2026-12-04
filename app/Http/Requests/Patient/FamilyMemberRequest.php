<?php

namespace App\Http\Requests\Patient;

use App\Services\Patients\FamilyMemberService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create and update. Same rules as the original family.py (fixed relationship / gender lists, digits-only mobile). */
class FamilyMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'patient';
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'min:2', 'max:150'],
            'relationship' => ['required', Rule::in(FamilyMemberService::RELATIONSHIPS)],
            'gender' => ['nullable', Rule::in(FamilyMemberService::GENDERS)],
            'dob' => ['nullable', 'date_format:Y-m-d', 'before:tomorrow', 'after:1900-01-01'],
            'mobile_number' => ['nullable', 'regex:/^\d{7,15}$/'],
            'address' => ['nullable', 'string', 'max:500'],
            'blood_group' => ['nullable', Rule::in(UpdateProfileRequest::BLOOD_GROUPS)],
            'allergies' => ['nullable', 'string', 'max:2000'],
            'emergency_contact' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'mobile_number.regex' => 'Mobile number must be 7 to 15 digits, digits only.',
            'relationship.in' => 'Please choose a valid relationship.',
            'dob.before' => 'Date of birth cannot be in the future.',
        ];
    }
}
