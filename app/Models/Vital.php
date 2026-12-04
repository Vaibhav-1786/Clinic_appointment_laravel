<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `vitals` (original ClinicConnect schema). */
class Vital extends Model
{
    protected $table = 'vitals';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'patient_id',
        'appointment_id',
        'recorded_by',
        'blood_pressure',
        'weight_kg',
        'blood_sugar',
        'temperature_f',
        'pulse',
        'spo2',
        'recorded_at',
        'systolic',
        'diastolic',
        'height_cm',
        'respiratory_rate',
        'notes',
        'recorded_by_role',
    ];

    protected function casts(): array
    {
        return [
        'patient_id' => 'integer',
        'appointment_id' => 'integer',
        'recorded_by' => 'integer',
        'weight_kg' => 'decimal:2',
        'blood_sugar' => 'decimal:2',
        'temperature_f' => 'decimal:2',
        'pulse' => 'integer',
        'spo2' => 'integer',
        'systolic' => 'integer',
        'diastolic' => 'integer',
        'height_cm' => 'decimal:1',
        'respiratory_rate' => 'integer',
        'recorded_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id', 'id');
    }
}
