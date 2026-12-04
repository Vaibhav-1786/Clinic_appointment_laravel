<?php

namespace App\Http\Requests\Billing;

use Illuminate\Foundation\Http\FormRequest;

/** Base: authorization is done by route middleware + policies in the controller, so requests only validate input. */
abstract class BillingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** Money inputs must be plain decimal strings (never floats / exponents). */
    public const MONEY = ['required', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/'];
}
