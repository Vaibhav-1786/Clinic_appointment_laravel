<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

/** `source` is derived server-side. The client may only say "this reviewed text was dictated" (`dictated`); the text is always saved as an editable DRAFT, never auto-signed. */
class ConsultationNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'chief_complaint' => ['nullable', 'string', 'max:5000'], 'examination' => ['nullable', 'string', 'max:5000'],
            'assessment' => ['nullable', 'string', 'max:5000'], 'plan' => ['nullable', 'string', 'max:5000'],
            'follow_up' => ['nullable', 'string', 'max:5000'], 'template_id' => ['nullable', 'integer'], 'dictated' => ['nullable', 'boolean'],
        ];
    }
}
