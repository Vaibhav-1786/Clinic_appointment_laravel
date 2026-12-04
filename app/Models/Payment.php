<?php

namespace App\Models;

use App\Exceptions\FinancialIntegrityException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `payments`: an APPEND-ONLY ledger. kind PAYMENT = money received; kind REFUND = money returned (a refund is a new row linked to the payment it
 * reverses, never an edit). verification: MANUAL = a person recorded it; PROVIDER_VERIFIED is reserved for a real gateway integration (none exists);
 * LEGACY_UNVERIFIED = rows imported from the original application.
 */
class Payment extends Model
{
    public const METHODS = ['Cash' => 'Cash', 'UPI' => 'UPI', 'Card' => 'Card', 'BANK_TRANSFER' => 'Bank transfer', 'OTHER' => 'Other', 'Online Payment' => 'Online payment (legacy)'];
    /** Methods staff may choose for NEW entries (Online Payment is legacy-only: it implies a gateway that does not exist). */
    public const NEW_METHODS = ['Cash', 'UPI', 'Card', 'BANK_TRANSFER', 'OTHER'];

    protected $table = 'payments';
    protected $primaryKey = 'id';
    public $timestamps = false;
    protected $fillable = [];   // created only by PaymentService via forceFill

    protected static function booted(): void
    {
        static::updating(function (Payment $p) {
            if ($p->isDirty(['amount', 'invoice_id', 'kind', 'method', 'payment_id']) || ($p->getOriginal('receipt_number') !== null && $p->isDirty('receipt_number'))) {
                throw new FinancialIntegrityException('Payments cannot be altered. Record a refund instead.');
            }
        });
        static::deleting(fn () => throw new FinancialIntegrityException('Payments cannot be deleted.'));
    }

    protected function casts(): array
    {
        return ['invoice_id' => 'integer', 'amount' => 'decimal:2', 'transaction_date' => 'datetime', 'refund_of_payment_id' => 'integer'];
    }

    public function isRefund(): bool
    {
        return $this->kind === 'REFUND';
    }

    /** Only money actually received counts: legacy rows marked Refunded/Cancelled/Pending never count as received. */
    public function countsAsReceived(): bool
    {
        return $this->kind === 'PAYMENT' && in_array($this->status, ['Paid', 'Partially Paid'], true);
    }

    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class, 'payment_id', 'id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id', 'id');
    }

    public function refundOf(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'refund_of_payment_id', 'id');
    }
}
