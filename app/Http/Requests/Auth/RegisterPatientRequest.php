<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Public patient registration. Role is NOT an input: it is hard-coded to "patient" by the controller.
 * Unknown/privileged fields (role, is_active, ...) are ignored because only validated() data is used.
 */
class RegisterPatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email:rfc', 'max:150', Rule::unique('users', 'email')],
            'mobile' => ['required', 'string', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'dob' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:500'],
            'state_id' => ['nullable', 'integer', Rule::exists('states', 'id')],
            // A city must belong to the chosen state (without a state nothing matches, so a lone city is rejected too).
            'city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')->where(fn ($q) => $q->where('state_id', $this->input('state_id')))],
            'area_name' => ['nullable', 'string', 'max:150'],
            'blood_group' => ['nullable', 'string', 'max:5'],
            'allergies' => ['nullable', 'string', 'max:2000'],
            'emergency_contact' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return ['city_id.exists' => 'The selected city does not belong to the selected state.'];
    }

    private function normalizeAreaName(): void
    {
        if ($this->has('area_name')) {
            $v = is_string($this->input('area_name')) ? trim(preg_replace('/\s+/u', ' ', $this->input('area_name'))) : $this->input('area_name');
            $this->merge(['area_name' => $v === '' ? null : $v]);
        }
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => trim((string) $this->input('email'))]);
        $this->normalizeAreaName();
    }
}
