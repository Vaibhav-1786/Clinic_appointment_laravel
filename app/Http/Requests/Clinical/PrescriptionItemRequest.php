<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PrescriptionItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'medicine_id' => ['nullable', 'integer', 'exists:medicines,id'],
            'medicine_name' => ['required_without:medicine_id', 'nullable', 'string', 'max:150'],
            'dosage' => ['nullable', 'string', 'max:50'],
            'frequency' => ['nullable', 'string', 'max:50'],
            'duration' => ['nullable', 'string', 'max:50'],
            'before_after_food' => ['nullable', Rule::in(['before', 'after', 'anytime'])],
            'quantity' => ['nullable', 'integer', 'between:1,999'],
            'instructions' => ['nullable', 'string', 'max:255'],
        ];
    }
}
