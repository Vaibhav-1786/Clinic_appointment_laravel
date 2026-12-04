<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `payment_transactions` (original ClinicConnect schema). */
class PaymentTransaction extends Model
{
    protected $table = 'payment_transactions';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'payment_id',
        'gateway_reference',
        'raw_response'
    ];

    protected function casts(): array
    {
        return [
        'payment_id' => 'integer',
        'created_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id', 'id');
    }
}
