<?php

namespace App\Http\Requests\Billing;



class InsuranceLinkRequest extends BillingRequest
{
    public function rules(): array
    {
        return ['insurance_profile_id' => ['nullable', 'integer'], 'claim_reference' => ['nullable', 'string', 'max:100']];
    }
}
