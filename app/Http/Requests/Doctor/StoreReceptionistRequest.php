<?php

namespace App\Http\Requests\Doctor;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A doctor adds a new receptionist to their own clinic/hospital (the clinic is never taken from the form). */
class StoreReceptionistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === User::ROLE_DOCTOR && (bool) $this->user()->is_active;
    }

    public function rules(): array
    {
        return [
            'full_name' => 'required|string|max:150',
            'email' => ['required', 'email:rfc', 'max:150', Rule::unique('users', 'email')],
            'mobile' => ['required', 'regex:/^[0-9+\-\s]{7,20}$/'],
            'gender' => 'nullable|in:Male,Female,Other',
            'dob' => 'nullable|date|before:today|after:1900-01-01',
            'address' => 'nullable|string|max:255',
            'emergency_contact' => ['nullable', 'regex:/^[0-9+\-\s]{7,20}$/'],
            'qualification' => 'nullable|string|max:150',
            'experience_years' => 'nullable|integer|min:0|max:60',
            'joining_date' => 'nullable|date',
            'notes' => 'nullable|string|max:500',
        ];
    }

    public function messages(): array
    {
        return ['email.unique' => 'An account with this e-mail already exists.'];
    }
}
