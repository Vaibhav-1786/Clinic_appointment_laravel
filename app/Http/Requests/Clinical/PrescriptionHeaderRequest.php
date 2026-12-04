<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class PrescriptionHeaderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['diagnosis_text' => ['nullable', 'string', 'max:1000'], 'notes' => ['nullable', 'string', 'max:2000']];
    }
}
