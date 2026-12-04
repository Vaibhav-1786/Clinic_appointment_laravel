<?php

namespace App\Http\Requests\Queue;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PriorityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['doctor', 'receptionist'], true);
    }

    public function rules(): array
    {
        return [
            'priority' => ['required', Rule::in(array_keys((array) config('clinicconnect.opd.priorities')))],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }
}
