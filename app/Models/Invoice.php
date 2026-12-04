<?php

namespace App\Models;

use App\Exceptions\FinancialIntegrityException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `invoices`. Lifecycle (status): DRAFT -> ISSUED -> PARTIALLY_PAID -> PAID, and VOID from DRAFT/ISSUED only (no net payments).
 * REFUNDED is a LEGACY-only state carried over from the original application's "Refunded" payment status; the new workflow never sets it.
 * Money columns are NOT mass-assignable: only InvoiceService writes them (from InvoiceCalculator). The database also freezes issued invoices.
 */
class Invoice extends Model
{
    public const DRAFT = 'DRAFT';
    public const ISSUED = 'ISSUED';
    public const PARTIALLY_PAID = 'PARTIALLY_PAID';
    public const PAID = 'PAID';
    public const VOID = 'VOID';
    public const REFUNDED = 'REFUNDED';

    /** Legal transitions (the service enforces them; every transition is written to invoice_events). */
    public const TRANSITIONS = [
        self::DRAFT => [self::ISSUED, self::VOID],
        self::ISSUED => [self::PARTIALLY_PAID, self::PAID, self::VOID],
        self::PARTIALLY_PAID => [self::ISSUED, self::PAID],
        self::PAID => [self::PARTIALLY_PAID, self::ISSUED],   // only through a controlled refund
        self::VOID => [],
        self::REFUNDED => [],
    ];

    protected $table = 'invoices';
    protected $primaryKey = 'id';
    const UPDATED_AT = 'updated_at';

    /** Non-financial columns only. Everything else is set explicitly by the billing services. */
    protected $fillable = ['appointment_id', 'patient_id', 'clinic_id'];

    protected static function booted(): void
    {
        static::updating(function (Invoice $i) {
            if ($i->getOriginal('status') !== self::DRAFT && $i->isDirty(['invoice_number', 'patient_id', 'clinic_id', 'appointment_id', 'subtotal', 'discount', 'tax_gst', 'total_amount'])) {
                throw new FinancialIntegrityException('An issued invoice cannot be edited. Void it and issue a corrected invoice.');
            }
        });
        static::deleting(fn () => throw new FinancialIntegrityException('Invoices cannot be deleted. Void them instead.'));
    }

    protected function casts(): array
    {
        return [
            'appointment_id' => 'integer', 'patient_id' => 'integer', 'clinic_id' => 'integer',
            'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'exempt_amount' => 'decimal:2', 'taxable_amount' => 'decimal:2',
            'tax_gst' => 'decimal:2', 'tax_cgst' => 'decimal:2', 'tax_sgst' => 'decimal:2', 'tax_igst' => 'decimal:2', 'total_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2', 'amount_refunded' => 'decimal:2', 'balance_due' => 'decimal:2', 'discount_value' => 'decimal:2',
            'needs_review' => 'boolean', 'gst_applied' => 'boolean', 'version' => 'integer',
            'created_at' => 'datetime', 'updated_at' => 'datetime', 'finalized_at' => 'datetime', 'voided_at' => 'datetime', 'discount_authorized_at' => 'datetime',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    /** Net money received (payments minus refunds), as paise-safe decimal string. */
    public function netPaid(): string
    {
        return \App\Support\Money::fromPaise(\App\Support\Money::toPaise($this->amount_paid) - \App\Support\Money::toPaise($this->amount_refunded));
    }

    public function invoiceItems(): HasMany
    {
        return $this->hasMany(InvoiceItem::class, 'invoice_id', 'id')->orderBy('sort_order')->orderBy('id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id', 'id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'clinic_id', 'id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'invoice_id', 'id')->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(InvoiceEvent::class, 'invoice_id', 'id')->orderBy('id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(BillingApproval::class, 'invoice_id', 'id')->orderByDesc('id');
    }

    public function insuranceProfile(): BelongsTo
    {
        return $this->belongsTo(InsuranceProfile::class, 'insurance_profile_id', 'id');
    }
}
