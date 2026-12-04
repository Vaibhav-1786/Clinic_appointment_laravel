<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `doctor_availability` (original ClinicConnect schema). */
class DoctorAvailability extends Model
{
    protected $table = 'doctor_availability';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'doctor_id',
        'clinic_id',
        'day_of_week',
        'start_time',
        'end_time',
        'consultation_type',
        'slot_duration_minutes',
        'is_active'
    ];

    protected function casts(): array
    {
        return [
        'doctor_id' => 'integer',
        'clinic_id' => 'integer',
        'day_of_week' => 'integer',
        'slot_duration_minutes' => 'integer',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        ];
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'clinic_id', 'id');
    }
}
