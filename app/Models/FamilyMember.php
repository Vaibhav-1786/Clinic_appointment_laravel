<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `family_members` (original ClinicConnect schema). */
class FamilyMember extends Model
{
    protected $table = 'family_members';
    protected $primaryKey = 'id';

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'full_name',
        'dob',
        'gender',
        'relationship',
        'mobile_number',
        'address',
        'blood_group',
        'allergies',
        'emergency_contact'
    ];

    protected function casts(): array
    {
        return [
        'patient_id' => 'integer',
        'dob' => 'date:Y-m-d',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        ];
    }

    public function appointmentRequests(): HasMany
    {
        return $this->hasMany(AppointmentRequest::class, 'family_member_id', 'id');
    }

    public function appointmentWaitlist(): HasMany
    {
        return $this->hasMany(AppointmentWaitlistEntry::class, 'family_member_id', 'id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'family_member_id', 'id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }

}
