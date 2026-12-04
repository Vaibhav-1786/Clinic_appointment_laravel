<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `appointment_requests` (original ClinicConnect schema). */
class AppointmentRequest extends Model
{
    protected $table = 'appointment_requests';
    protected $primaryKey = 'id';

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'patient_id',
        'family_member_id',
        'doctor_id',
        'clinic_id',
        'requested_date',
        'requested_time',
        'reason',
        'consultation_mode'
    ];

    protected function casts(): array
    {
        return [
        'patient_id' => 'integer',
        'family_member_id' => 'integer',
        'doctor_id' => 'integer',
        'clinic_id' => 'integer',
        'requested_date' => 'date:Y-m-d',
        'receptionist_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        ];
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

    public function receptionist(): BelongsTo
    {
        return $this->belongsTo(Receptionist::class, 'receptionist_id', 'id');
    }

    public function familyMember(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'family_member_id', 'id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'request_id', 'id');
    }

}
