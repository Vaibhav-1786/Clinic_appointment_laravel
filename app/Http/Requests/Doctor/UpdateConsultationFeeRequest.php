<?php

namespace App\Http\Requests\Doctor;

use App\Services\Clinics\DoctorFeeService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The doctor changes THEIR OWN consultation fee. The only accepted input is the amount: a doctor id / clinic id / any other field in the
 * request is ignored (the controller uses validated() and the authenticated user's own doctor profile).
 * Rules: numeric, 0 .. 1,000,000, at most two decimals (the regex is checked on the raw string, so no float rounding can hide a 3rd decimal).
 */
class UpdateConsultationFeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'doctor' && $this->user()->doctor !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('consultation_fee'))) {
            $this->merge(['consultation_fee' => trim($this->input('consultation_fee'))]);
        }
    }

    public function rules(): array
    {
        return [
            'consultation_fee' => ['required', 'numeric', 'min:0', 'max:'.(int) DoctorFeeService::MAX, 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
        ];
    }

    public function attributes(): array
    {
        return ['consultation_fee' => 'consultation fee'];
    }

    public function messages(): array
    {
        return [
            'consultation_fee.regex' => 'Enter an amount in rupees with at most two decimal places, for example 800 or 800.50.',
            'consultation_fee.max' => 'The consultation fee cannot be more than ₹1,000,000.',
            'consultation_fee.min' => 'The consultation fee cannot be negative.',
            'consultation_fee.numeric' => 'Enter the fee as a number.',
        ];
    }

    /** Never reuse the rejected value in the form of a different doctor; only the doctor's own typed value is flashed. */
    protected function getRedirectUrl(): string
    {
        return route('doctor.dashboard');
    }
}
