<?php

namespace App\Http\Requests\Billing;

use Illuminate\Validation\Rule;

class DecisionRequest extends BillingRequest
{
    public function rules(): array
    {
        return ['decision' => ['required', Rule::in(['approve', 'reject'])], 'reason' => ['nullable', 'string', 'max:255', 'required_if:decision,reject']];
    }
}
