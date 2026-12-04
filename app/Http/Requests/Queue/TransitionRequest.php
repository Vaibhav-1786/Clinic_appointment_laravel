<?php

namespace App\Http\Requests\Queue;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['doctor', 'receptionist'], true);
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['Waiting', 'Called', 'In Consultation', 'Completed', 'Cancelled', 'No Show', 'Skipped'])],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
