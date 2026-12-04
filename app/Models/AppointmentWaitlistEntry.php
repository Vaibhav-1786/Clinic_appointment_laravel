<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `appointment_waitlist` (original ClinicConnect schema). */
class AppointmentWaitlistEntry extends Model
{
    protected $table = 'appointment_waitlist';
    protected $primaryKey = 'id';

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'patient_id',
        'family_member_id',
        'doctor_id',
        'clinic_id',
        'preferred_date',
        'preferred_time_start',
        'preferred_time_end',
        'appointment_type',
        'reason'
    ];

    protected function casts(): array
    {
        return [
        'patient_id' => 'integer',
        'family_member_id' => 'integer',
        'doctor_id' => 'integer',
        'clinic_id' => 'integer',
        'preferred_date' => 'date:Y-m-d',
        'notified_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }

    public function familyMember(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'family_member_id', 'id');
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
