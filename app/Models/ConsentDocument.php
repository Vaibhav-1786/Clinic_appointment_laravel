<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `consent_documents` (original ClinicConnect schema). */
class ConsentDocument extends Model
{
    protected $table = 'consent_documents';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'patient_id',
        'doc_type',
        'title',
        'notes',
        'is_signed',
        'signature_name',
        'signed_at'
    ];

    protected function casts(): array
    {
        return [
        'patient_id' => 'integer',
        'is_signed' => 'boolean',
        'signed_at' => 'datetime',
        'created_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }
}
