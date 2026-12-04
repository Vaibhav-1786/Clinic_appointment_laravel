<?php

namespace App\Http\Requests\Billing;



class ReasonRequest extends BillingRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:255']];
    }
}
