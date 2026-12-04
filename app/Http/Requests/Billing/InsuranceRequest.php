<?php

namespace App\Http\Requests\Billing;

use App\Services\Billing\InsuranceService;
use Illuminate\Validation\Rule;

class InsuranceRequest extends BillingRequest
{
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', 'min:2', 'max:150'],
            'policy_number' => ['required', 'string', 'min:3', 'max:100', 'regex:/^[\p{L}\p{N} ._\/-]+$/u'],
            'member_id' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N} ._\/-]*$/u'],
            'policy_holder_name' => ['nullable', 'string', 'max:150'],
            'family_member_id' => ['nullable', 'integer'],
            'policy_type' => ['required', Rule::in(InsuranceService::TYPES)],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'sum_insured' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'coverage_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'coverage_details' => ['nullable', 'string', 'max:2000'],
            'is_primary' => ['nullable', 'boolean'],
        ];
    }
}
