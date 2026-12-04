<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `video_sessions` (original ClinicConnect schema). */
class VideoSession extends Model
{
    protected $table = 'video_sessions';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'appointment_id',
        'patient_id',
        'doctor_id',
        'clinic_id',
        'status',
        'patient_joined_at',
        'patient_left_at',
        'doctor_joined_at',
        'doctor_left_at',
        'started_at',
        'ended_at',
        'end_reason',
        'ended_by_role'
    ];

    protected function casts(): array
    {
        return [
        'appointment_id' => 'integer',
        'patient_id' => 'integer',
        'doctor_id' => 'integer',
        'clinic_id' => 'integer',
        'patient_joined_at' => 'datetime',
        'patient_left_at' => 'datetime',
        'doctor_joined_at' => 'datetime',
        'doctor_left_at' => 'datetime',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'created_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id', 'id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'clinic_id', 'id');
    }

    public function videoSignals(): HasMany
    {
        return $this->hasMany(VideoSignal::class, 'session_id', 'id');
    }
}
