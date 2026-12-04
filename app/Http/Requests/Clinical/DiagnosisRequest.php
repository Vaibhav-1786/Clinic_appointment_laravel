<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class DiagnosisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'diagnosis_text' => ['required', 'string', 'min:2', 'max:1000'],
            'icd_code' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z][0-9A-Za-z]{1,2}(\.[0-9A-Za-z]{1,4})?$/'],
            'is_primary' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['icd_code.regex' => 'Use an ICD-10 style code such as J06.9, or leave it blank.'];
    }
}
