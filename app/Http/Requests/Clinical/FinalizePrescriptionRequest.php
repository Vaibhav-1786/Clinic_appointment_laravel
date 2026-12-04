<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class FinalizePrescriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['acknowledge' => ['nullable', 'boolean'], 'ack_reason' => ['nullable', 'string', 'max:255']];
    }
}
