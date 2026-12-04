<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Public discovery filters. Bad values are rejected, never passed to a query. */
class ClinicFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'state_id' => ['nullable', 'integer', 'min:1'],
            'city_id' => ['nullable', 'integer', 'min:1'],
            'area_id' => ['nullable', 'integer', 'min:1'],   // legacy: old bookmarked links keep working
            'area_name' => ['nullable', 'string', 'max:150'],
            'q' => ['nullable', 'string', 'max:100'],
            'specialization' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ];
    }
}
