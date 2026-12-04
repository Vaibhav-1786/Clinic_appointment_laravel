<?php

namespace App\Http\Requests\Clinical;

use App\Services\Clinical\MedicineCatalogueService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MedicineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;     // the controller authorizes through MedicinePolicy
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'generic_name' => ['nullable', 'string', 'max:150'],
            'strength' => ['nullable', 'string', 'max:60', 'regex:/^[\pL\pN .,%\/+\-µ]+$/u'],
            'dosage_form' => ['nullable', 'string', Rule::in(MedicineCatalogueService::FORMS)],
            'category' => ['nullable', 'string', 'max:100'],
            'allergen_tags' => ['nullable', 'string', 'max:255'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'stock' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'expiry_date' => ['nullable', 'date'],
            'supplier' => ['nullable', 'string', 'max:150'],
            'batch_number' => ['nullable', 'string', 'max:100'],
        ];
    }
}
