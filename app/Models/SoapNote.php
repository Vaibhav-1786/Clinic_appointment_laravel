<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `soap_notes` (original ClinicConnect schema). */
class SoapNote extends Model
{
    protected $table = 'soap_notes';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'appointment_id',
        'subjective',
        'objective',
        'assessment',
        'plan'
    ];

    protected function casts(): array
    {
        return [
        'appointment_id' => 'integer',
        'created_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id', 'id');
    }
}
