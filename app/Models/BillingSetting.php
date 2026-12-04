<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Per-clinic billing configuration, read by InvoiceService / ReceiptService / invoice views.
 * The Admin "Billing Settings" screen was removed: nothing in the application writes this table any more, but every existing row keeps
 * being honoured exactly as before (so historical and new invoices, GST and receptionist discount limits do not change).
 * A clinic WITHOUT a row uses the documented safe defaults below: GST off, receptionist discount limit 10% / INR 500.
 */
class BillingSetting extends Model
{
    protected $table = 'billing_settings';
    protected $primaryKey = 'clinic_id';
    public $incrementing = false;
    const CREATED_AT = null;
    protected $fillable = ['gst_enabled', 'legal_name', 'gstin', 'state_code', 'invoice_footer', 'receptionist_discount_max_percent', 'receptionist_discount_max_amount'];

    protected function casts(): array
    {
        return ['gst_enabled' => 'boolean', 'receptionist_discount_max_percent' => 'decimal:2', 'receptionist_discount_max_amount' => 'decimal:2'];
    }

    public static function forClinic(int $clinicId): self
    {
        return self::query()->find($clinicId) ?? (new self)->forceFill([
            'clinic_id' => $clinicId, 'gst_enabled' => false, 'receptionist_discount_max_percent' => '10.00', 'receptionist_discount_max_amount' => '500.00',
        ]);
    }
}
