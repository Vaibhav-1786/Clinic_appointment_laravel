<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `doctor_applications` (original ClinicConnect schema). */
class DoctorApplication extends Model
{
    protected $table = 'doctor_applications';
    protected $primaryKey = 'id';

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'status',
        'full_name',
        'first_name',
        'middle_name',
        'last_name',
        'dob',
        'gender',
        'mobile',
        'email',
        'address',
        'state_id',
        'city_id',
        'area_id',
        'area_name',
        'photo_path',
        'specialization',
        'qualification',
        'university',
        'registration_number',
        'registration_authority',
        'registration_year',
        'experience_years',
        'consultation_fee',
        'appointment_duration_minutes',
        'bio',
        'languages_known',
        'existing_clinic_id',
        'clinic_name',
        'org_type',
        'clinic_state_id',
        'clinic_city_id',
        'clinic_area_id',
        'clinic_area_name',
        'clinic_address',
        'clinic_pincode',
        'map_location',
        'clinic_phone',
        'clinic_email',
        'clinic_emergency_contact',
        'clinic_website',
        'opening_time',
        'closing_time',
        'working_days',
        'emergency_service',
        'consultation_rooms',
        'beds',
        'facilities',
        'about',
        'admin_note',
        'rejection_reason',
        'created_by_admin_id',
        'reviewed_by_admin_id',
        'reviewed_at',
        'resulting_doctor_id',
        'resulting_clinic_id',
        'info_requested_at',
        'info_requested_note'
    ];

    public const STATUS_PENDING = 'PENDING';
    public const STATUS_UNDER_REVIEW = 'UNDER_REVIEW';
    public const STATUS_APPROVED = 'APPROVED';
    public const STATUS_REJECTED = 'REJECTED';
    public const STATUS_MORE_INFO = 'MORE_INFORMATION_REQUIRED';

    protected function casts(): array
    {
        return [
        'dob' => 'date:Y-m-d',
        'state_id' => 'integer',
        'city_id' => 'integer',
        'area_id' => 'integer',
        'registration_year' => 'integer',
        'experience_years' => 'integer',
        'consultation_fee' => 'decimal:2',
        'appointment_duration_minutes' => 'integer',
        'existing_clinic_id' => 'integer',
        'clinic_state_id' => 'integer',
        'clinic_city_id' => 'integer',
        'clinic_area_id' => 'integer',
        'emergency_service' => 'boolean',
        'consultation_rooms' => 'integer',
        'beds' => 'integer',
        'created_by_admin_id' => 'integer',
        'reviewed_by_admin_id' => 'integer',
        'reviewed_at' => 'datetime',
        'resulting_doctor_id' => 'integer',
        'resulting_clinic_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'info_requested_at' => 'datetime',
        ];
    }

    public function applicationRiskScores(): HasMany
    {
        return $this->hasMany(ApplicationRiskScore::class, 'application_id', 'id');
    }

    public function applicationTimelineEvents(): HasMany
    {
        return $this->hasMany(ApplicationTimelineEvent::class, 'application_id', 'id');
    }

    public function existingClinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'existing_clinic_id', 'id');
    }

    public function resultingDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'resulting_doctor_id', 'id');
    }

    public function resultingClinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'resulting_clinic_id', 'id');
    }

    public function doctorDocuments(): HasMany
    {
        return $this->hasMany(DoctorDocument::class, 'application_id', 'id');
    }

    public function duplicateDetectionResults(): HasMany
    {
        return $this->hasMany(DuplicateDetectionResult::class, 'application_id', 'id');
    }

    public function organizationRecommendations(): HasMany
    {
        return $this->hasMany(OrganizationRecommendation::class, 'application_id', 'id');
    }
}
