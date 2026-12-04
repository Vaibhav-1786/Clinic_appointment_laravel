<?php

namespace App\Http\Requests\Receptionist;

use App\Services\Appointments\PhoneBookingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** clinic_id is NOT accepted: the clinic is always the one the receptionist logged in to. */
class PhoneBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return app(\App\Services\Clinics\FrontDesk::class)->isDeskStaff($this->user());
    }

    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'integer'],
            'family_member_id' => ['nullable', 'integer'],
            'doctor_id' => ['required', 'integer', Rule::exists('doctors', 'id')],
            'requested_date' => ['required', 'date_format:Y-m-d'],
            'requested_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'],
            'method' => ['required', Rule::in(array_keys(PhoneBookingService::METHODS))],
            'outcome' => ['required', Rule::in(['confirm', 'pending'])],
            'reason' => ['nullable', 'string', 'max:1000'],
            'consultation_mode' => ['nullable', Rule::in(['IN_PERSON', 'ONLINE'])],
        ];
    }

    public function messages(): array
    {
        return [
            'patient_id.required' => 'Please search for and select a patient, or register a new one.',
            'method.required' => 'Please choose how the booking was received.',
            'outcome.required' => 'Please choose whether to confirm now or save as pending.',
            'requested_time.regex' => 'Please pick a time from the list of available slots.',
        ];
    }
}
