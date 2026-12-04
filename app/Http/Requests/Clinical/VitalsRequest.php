<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

/** Hard plausibility limits (reject impossible entries). Reference-range flags are separate and informational. */
class VitalsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // resource authorization happens in the controller via policies
    }

    public function rules(): array
    {
        return [
            'systolic' => ['nullable', 'integer', 'between:50,300'],
            'diastolic' => ['nullable', 'integer', 'between:30,200'],
            'pulse' => ['nullable', 'integer', 'between:20,250'],
            'temperature_f' => ['nullable', 'numeric', 'between:80,115'],
            'spo2' => ['nullable', 'integer', 'between:50,100'],
            'respiratory_rate' => ['nullable', 'integer', 'between:4,80'],
            'weight_kg' => ['nullable', 'numeric', 'between:0.5,500'],
            'height_cm' => ['nullable', 'numeric', 'between:30,260'],
            'blood_sugar' => ['nullable', 'numeric', 'between:10,1000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['temperature_f' => 'temperature (°F)', 'spo2' => 'SpO₂', 'weight_kg' => 'weight (kg)', 'height_cm' => 'height (cm)', 'blood_sugar' => 'blood sugar (mg/dL)'];
    }
}
