<?php

namespace App\Http\Requests\Billing;

use App\Models\Payment;
use Illuminate\Validation\Rule;

class RecordPaymentRequest extends BillingRequest
{
    public function rules(): array
    {
        return [
            'amount' => self::MONEY,
            'method' => ['required', Rule::in(Payment::NEW_METHODS)],
            'payer_type' => ['nullable', Rule::in(['PATIENT', 'INSURER'])],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{16,64}$/'],
        ];
    }
}
