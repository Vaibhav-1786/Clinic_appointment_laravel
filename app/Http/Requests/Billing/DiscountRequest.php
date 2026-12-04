<?php

namespace App\Http\Requests\Billing;

use Illuminate\Validation\Rule;

class DiscountRequest extends BillingRequest
{
    public function rules(): array
    {
        return [
            'discount_type' => ['required', Rule::in(['NONE', 'FIXED', 'PERCENT'])],
            'discount_value' => ['required_unless:discount_type,NONE', 'nullable', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'discount_reason' => ['required_unless:discount_type,NONE', 'nullable', 'string', 'min:5', 'max:255'],
            'expected_version' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
