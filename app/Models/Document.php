<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `documents` (original ClinicConnect schema). */
class Document extends Model
{
    protected $table = 'documents';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'patient_id',
        'parent_document_id',
        'version_number',
        'is_latest',
        'status',
        'uploaded_by',
        'doc_type',
        'file_path',
        'original_name',
        'insurance_profile_id',
        'expires_on',
        'mime_type',
        'size_bytes'
    ];

    protected function casts(): array
    {
        return [
        'expires_on' => 'date',
        'patient_id' => 'integer',
        'parent_document_id' => 'integer',
        'version_number' => 'integer',
        'is_latest' => 'boolean',
        'uploaded_by' => 'integer',
        'created_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }

    public function parentDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'parent_document_id', 'id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'parent_document_id', 'id');
    }

    public function insuranceProfile(): BelongsTo
    {
        return $this->belongsTo(InsuranceProfile::class, 'insurance_profile_id', 'id');
    }
}
