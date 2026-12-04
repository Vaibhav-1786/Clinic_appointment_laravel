<?php

namespace App\Http\Requests\Billing;

use App\Models\InvoiceItem;
use Illuminate\Validation\Rule;

class ItemRequest extends BillingRequest
{
    public function rules(): array
    {
        return [
            'item_type' => ['required', Rule::in(array_keys(InvoiceItem::TYPES))],
            'description' => ['required', 'string', 'min:2', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1', 'max:9999'],
            'unit_price' => self::MONEY,
            'tax_category_id' => ['nullable', 'integer', 'exists:tax_categories,id'],
            'expected_version' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
