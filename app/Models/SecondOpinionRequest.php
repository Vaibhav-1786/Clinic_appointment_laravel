<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `second_opinion_requests` (original ClinicConnect schema). */
class SecondOpinionRequest extends Model
{
    protected $table = 'second_opinion_requests';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'patient_id',
        'prescription_id',
        'appointment_id',
        'original_doctor_id',
        'target_doctor_id',
        'patient_note',
        'consent_given',
        'status',
        'opinion_text',
        'responded_at',
        'consent_id',
        'open_key',
        'cancelled_at',
        'accepted_at'
    ];

    protected function casts(): array
    {
        return [
        'cancelled_at' => 'datetime',
        'accepted_at' => 'datetime',
        'patient_id' => 'integer',
        'prescription_id' => 'integer',
        'appointment_id' => 'integer',
        'original_doctor_id' => 'integer',
        'target_doctor_id' => 'integer',
        'consent_given' => 'boolean',
        'responded_at' => 'datetime',
        'created_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class, 'prescription_id', 'id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id', 'id');
    }

    public function originalDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'original_doctor_id', 'id');
    }

    public function targetDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'target_doctor_id', 'id');
    }
}
