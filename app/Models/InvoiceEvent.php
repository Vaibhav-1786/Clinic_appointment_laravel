<?php

namespace App\Models;

use App\Exceptions\FinancialIntegrityException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only financial history for an invoice (status changes, payments, refunds, discounts, approvals). Enforced in the model AND by triggers. */
class InvoiceEvent extends Model
{
    protected $table = 'invoice_events';
    const UPDATED_AT = null;
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new FinancialIntegrityException('Financial history is append-only.'));
        static::deleting(fn () => throw new FinancialIntegrityException('Financial history is append-only.'));
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'created_at' => 'datetime'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }
}
