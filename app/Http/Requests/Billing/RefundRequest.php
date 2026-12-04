<?php

namespace App\Http\Requests\Billing;



class RefundRequest extends BillingRequest
{
    public function rules(): array
    {
        return ['amount' => self::MONEY, 'reason' => ['required', 'string', 'min:5', 'max:255']];
    }
}
