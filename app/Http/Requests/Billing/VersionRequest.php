<?php

namespace App\Http\Requests\Billing;



class VersionRequest extends BillingRequest
{
    public function rules(): array
    {
        return ['expected_version' => ['nullable', 'integer', 'min:0']];
    }
}
