<?php

namespace App\Models;

use App\Exceptions\FinancialIntegrityException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `invoice_items`. Only editable while the parent invoice is DRAFT (model guard + database trigger). Money columns are set by the service. */
class InvoiceItem extends Model
{
    public const TYPES = ['consultation' => 'Consultation', 'followup' => 'Follow-up consultation', 'service' => 'Clinical service', 'lab' => 'Laboratory', 'medicine' => 'Medicine', 'other' => 'Other charge'];

    protected $table = 'invoice_items';
    protected $primaryKey = 'id';
    public $timestamps = false;
    protected $fillable = ['invoice_id', 'item_type', 'description', 'quantity', 'unit_price'];

    protected static function booted(): void
    {
        $guard = function (InvoiceItem $i) {
            $status = Invoice::query()->whereKey($i->invoice_id)->value('status');
            if ($status !== null && $status !== Invoice::DRAFT) {
                throw new FinancialIntegrityException('Lines of an issued invoice cannot be changed.');
            }
        };
        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    protected function casts(): array
    {
        return [
            'invoice_id' => 'integer', 'quantity' => 'integer', 'unit_price' => 'decimal:2', 'line_total' => 'decimal:2', 'discount_allocated' => 'decimal:2',
            'taxable_amount' => 'decimal:2', 'tax_rate_percent' => 'decimal:2', 'tax_cgst' => 'decimal:2', 'tax_sgst' => 'decimal:2', 'tax_igst' => 'decimal:2', 'is_exempt' => 'boolean',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id', 'id');
    }
}
