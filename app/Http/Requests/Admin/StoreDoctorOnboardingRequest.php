<?php

namespace App\Http\Requests\Admin;

use App\Models\DoctorApplication;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Admin "add verified doctor" form: personal details, professional details, documents and clinic/hospital. */
class StoreDoctorOnboardingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === User::ROLE_ADMIN && (bool) $this->user()->is_active;
    }

    protected function prepareForValidation(): void
    {
        foreach (['area_name', 'clinic_area_name'] as $k) {
            if ($this->has($k) && is_string($this->input($k))) {
                $v = trim(preg_replace('/\s+/u', ' ', $this->input($k)));
                $this->merge([$k => $v === '' ? null : $v]);
            }
        }
    }

    public function rules(): array
    {
        $file = ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'];
        $open = [DoctorApplication::STATUS_PENDING, DoctorApplication::STATUS_UNDER_REVIEW, DoctorApplication::STATUS_MORE_INFO];

        return [
            // personal information
            'first_name' => 'required|string|max:60',
            'middle_name' => 'nullable|string|max:60',
            'last_name' => 'required|string|max:60',
            'dob' => 'required|date|before:today|after:1900-01-01',
            'gender' => 'required|in:Male,Female,Other',
            'mobile' => ['required', 'regex:/^[0-9+\-\s]{7,20}$/'],
            'email' => ['required', 'email:rfc', 'max:150', Rule::unique('users', 'email'), Rule::unique('doctor_applications', 'email')->whereIn('status', $open)],
            'address' => 'required|string|max:255',
            'state_id' => 'required|integer|exists:states,id',
            'city_id' => ['required', 'integer', Rule::exists('cities', 'id')->where('state_id', $this->input('state_id'))],
            'area_name' => 'nullable|string|max:150',

            // professional information
            'specialization' => 'required|string|max:100',
            'qualification' => 'required|string|max:150',
            'university' => 'nullable|string|max:150',
            'registration_number' => 'required|string|max:60',
            'registration_authority' => 'required|string|max:120',
            'registration_year' => 'nullable|integer|min:1950|max:'.now()->year,
            'experience_years' => 'required|integer|min:0|max:70',
            'consultation_fee' => 'nullable|numeric|min:0|max:1000000',
            'languages_known' => 'nullable|string|max:150',
            'bio' => 'nullable|string|max:1000',

            // professional documents
            'degree_certificate' => ['required', ...$file],
            'medical_registration_certificate' => ['required', ...$file],
            'identity_proof' => ['required', ...$file],
            'additional_certificate' => ['nullable', ...$file],
            'profile_photo' => ['nullable', ...$file],
            'documents_verified' => 'accepted',

            // clinic / hospital
            'clinic_mode' => 'required|in:existing,new',
            'existing_clinic_id' => ['required_if:clinic_mode,existing', 'nullable', 'integer', Rule::exists('clinics', 'id')->where('status', 'active')->where('approval_status', 'APPROVED')],
            'clinic_name' => 'required_if:clinic_mode,new|nullable|string|max:150',
            'org_type' => 'required_if:clinic_mode,new|nullable|in:clinic,hospital,diagnostic_center,multi_speciality_hospital,other',
            'clinic_state_id' => 'required_if:clinic_mode,new|nullable|integer|exists:states,id',
            'clinic_city_id' => ['required_if:clinic_mode,new', 'nullable', 'integer', Rule::exists('cities', 'id')->where('state_id', $this->input('clinic_state_id'))],
            // Free text. Required for a NEW clinic by business rule (so it is discoverable by area); no Areas-table row is needed.
            'clinic_area_name' => 'required_if:clinic_mode,new|nullable|string|max:150',
            'clinic_address' => 'required_if:clinic_mode,new|nullable|string|max:255',
            'clinic_pincode' => ['nullable', 'regex:/^[0-9]{4,10}$/'],
            'clinic_phone' => ['required_if:clinic_mode,new', 'nullable', 'regex:/^[0-9+\-\s]{7,20}$/'],
            'clinic_email' => 'nullable|email:rfc|max:150',
            'opening_time' => 'nullable|required_with:closing_time|date_format:H:i',
            'closing_time' => 'nullable|required_with:opening_time|date_format:H:i|after:opening_time',
        ];
    }

    public function attributes(): array
    {
        return ['dob' => 'date of birth', 'documents_verified' => 'document verification confirmation', 'clinic_city_id' => 'clinic city', 'clinic_state_id' => 'clinic state', 'clinic_address' => 'clinic address', 'area_name' => 'area', 'clinic_area_name' => 'clinic area', 'clinic_name' => 'clinic or hospital name'];
    }
}
