<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `receptionists` (original ClinicConnect schema). */
class Receptionist extends Model
{
    protected $table = 'receptionists';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'user_id',
        'receptionist_code',
        'full_name',
        'qualification',
        'experience_years',
        'clinic_id',
        'access_type',
        'added_by_doctor_id',
        'mobile',
        'address',
        'gender',
        'dob',
        'joining_date',
        'emergency_contact',
        'photo_path',
        'notes',
        'is_active'
    ];

    protected function casts(): array
    {
        return [
        'user_id' => 'integer',
        'clinic_id' => 'integer',
        'experience_years' => 'integer',
        'added_by_doctor_id' => 'integer',
        'dob' => 'date:Y-m-d',
        'joining_date' => 'date:Y-m-d',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        ];
    }

    public function appointmentRequests(): HasMany
    {
        return $this->hasMany(AppointmentRequest::class, 'receptionist_id', 'id');
    }

    public function receptionistDepartmentAccess(): HasMany
    {
        return $this->hasMany(ReceptionistDepartmentAccess::class, 'receptionist_id', 'id');
    }

    public function receptionistDoctorAccess(): HasMany
    {
        return $this->hasMany(ReceptionistDoctorAccess::class, 'receptionist_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
