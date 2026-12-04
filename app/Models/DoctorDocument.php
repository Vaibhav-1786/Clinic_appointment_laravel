<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `doctor_documents` (original ClinicConnect schema). */
class DoctorDocument extends Model
{
    protected $table = 'doctor_documents';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_VERIFIED = 'VERIFIED';
    public const STATUS_REJECTED = 'REJECTED';
    public const STATUS_EXPIRED = 'EXPIRED';

    protected $fillable = [
        'doctor_id',
        'application_id',
        'doc_type',
        'file_path',
        'original_name',
        'uploaded_at',
        'issue_date',
        'expiry_date',
        'stored_name',
        'mime_type',
        'size_bytes',
        'replaces_document_id',
        'status',
        'verified_by_admin_id',
        'verified_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
        'doctor_id' => 'integer',
        'application_id' => 'integer',
        'uploaded_at' => 'datetime',
        'issue_date' => 'date:Y-m-d',
        'expiry_date' => 'date:Y-m-d',
        'verified_by_admin_id' => 'integer',
        'verified_at' => 'datetime',
        'replaces_document_id' => 'integer',
        'size_bytes' => 'integer',
        'expiry_alerted_30' => 'boolean',
        'expiry_alerted_15' => 'boolean',
        'expiry_alerted_7' => 'boolean',
        'expiry_alerted_0' => 'boolean',
        ];
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_admin_id', 'id');
    }

    public function isExpired(): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->isPast();
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(DoctorApplication::class, 'application_id', 'id');
    }
}
