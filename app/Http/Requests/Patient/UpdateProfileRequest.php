<?php

namespace App\Http\Requests\Patient;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Editable fields only. Anything else in the request (role, email, patient_code, user_id, is_active, patient_id ...)
 * is ignored because the controller uses validated() exclusively.
 */
class UpdateProfileRequest extends FormRequest
{
    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    public function authorize(): bool
    {
        return $this->user()?->role === 'patient';
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('area_name') && is_string($this->input('area_name'))) {
            $v = trim(preg_replace('/\s+/u', ' ', $this->input('area_name')));
            $this->merge(['area_name' => $v === '' ? null : $v]);
        }
    }

    public function rules(): array
    {
        $patient = $this->user()->patient;
        $current = $patient?->blood_group;

        return [
            'full_name' => ['sometimes', 'required', 'string', 'min:2', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'dob' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before:tomorrow', 'after:1900-01-01'],
            'gender' => ['sometimes', 'nullable', Rule::in(['Male', 'Female', 'Other'])],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'state_id' => ['sometimes', 'nullable', 'integer', Rule::exists('states', 'id')],
            // No 'sometimes' on city_id: an area without a city must fail on the CITY field. A partial update may omit
            // state/city, in which case the SAVED ones are what the new child location is checked against.
            'city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')->where(fn ($q) => $q->where('state_id', $this->input('state_id', $patient?->state_id)))],
            // Free text. The legacy area_id is never accepted from the browser.
            'area_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            // Legacy free-text values already stored stay valid when unchanged; anything NEW must be a real blood group.
            'blood_group' => ['sometimes', 'nullable', 'string', 'max:5', function ($attr, $value, $fail) use ($current) {
                if ($value !== null && $value !== $current && ! in_array($value, self::BLOOD_GROUPS, true)) {
                    $fail('Please choose a valid blood group.');
                }
            }],
            'allergies' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'emergency_contact' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'city_id.exists' => 'The selected city does not belong to the selected state.',
            'dob.before' => 'Date of birth cannot be in the future.',
            'phone.regex' => 'Please enter a valid phone number.',
        ];
    }
}
