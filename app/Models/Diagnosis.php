<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `diagnoses` (original ClinicConnect schema). */
class Diagnosis extends Model
{
    protected $table = 'diagnoses';
    protected $primaryKey = 'id';

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'appointment_id',
        'doctor_id',
        'patient_id',
        'diagnosis_text',
        'icd_code',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
        'appointment_id' => 'integer',
        'doctor_id' => 'integer',
        'patient_id' => 'integer',
        'is_primary' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id', 'id');
    }
}
