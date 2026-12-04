<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Table `doctors` (original ClinicConnect schema). */
class Doctor extends Model
{
    protected $table = 'doctors';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'user_id',
        'doctor_code',
        'full_name',
        'first_name',
        'middle_name',
        'last_name',
        'dob',
        'gender',
        'mobile',
        'address',
        'state_id',
        'city_id',
        'area_id',
        'area_name',
        'latitude',
        'longitude',
        'specialization',
        'department',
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
        'verification_status',
        'is_active',
        'verification_note',
        'rejection_reason',
        'created_by_admin_id',
        'approved_at',
        'photo_path'
    ];

    protected function casts(): array
    {
        return [
        'user_id' => 'integer',
        'dob' => 'date:Y-m-d',
        'state_id' => 'integer',
        'city_id' => 'integer',
        'area_id' => 'integer',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'registration_year' => 'integer',
        'experience_years' => 'integer',
        'consultation_fee' => 'decimal:2',
        'appointment_duration_minutes' => 'integer',
        'is_active' => 'boolean',
        'created_by_admin_id' => 'integer',
        'approved_at' => 'datetime',
        'created_at' => 'datetime',
        ];
    }

    public function appointmentRequests(): HasMany
    {
        return $this->hasMany(AppointmentRequest::class, 'doctor_id', 'id');
    }

    public function appointmentWaitlist(): HasMany
    {
        return $this->hasMany(AppointmentWaitlistEntry::class, 'doctor_id', 'id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'doctor_id', 'id');
    }

    public function careChecklistItems(): HasMany
    {
        return $this->hasMany(CareChecklistItem::class, 'doctor_id', 'id');
    }

    public function clinicDoctors(): HasMany
    {
        return $this->hasMany(ClinicDoctor::class, 'doctor_id', 'id');
    }

    public function consultationNotes(): HasMany
    {
        return $this->hasMany(ConsultationNote::class, 'doctor_id', 'id');
    }

    public function doctorApplications(): HasMany
    {
        return $this->hasMany(DoctorApplication::class, 'resulting_doctor_id', 'id');
    }

    public function doctorAvailability(): HasMany
    {
        return $this->hasMany(DoctorAvailability::class, 'doctor_id', 'id');
    }

    public function doctorDocuments(): HasMany
    {
        return $this->hasMany(DoctorDocument::class, 'doctor_id', 'id');
    }

    public function doctorLeaves(): HasMany
    {
        return $this->hasMany(DoctorLeave::class, 'doctor_id', 'id');
    }

    public function doctorNoteTemplates(): HasMany
    {
        return $this->hasMany(DoctorNoteTemplate::class, 'doctor_id', 'id');
    }

    public function doctorQrProfile(): HasOne
    {
        return $this->hasOne(DoctorQrProfile::class, 'doctor_id', 'id');
    }

    public function doctorVerificationBadges(): HasMany
    {
        return $this->hasMany(DoctorVerificationBadge::class, 'doctor_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function duplicateDetectionResultsByDoctor(): HasMany
    {
        return $this->hasMany(DuplicateDetectionResult::class, 'doctor_id', 'id');
    }

    public function duplicateDetectionResultsByMatchedDoctor(): HasMany
    {
        return $this->hasMany(DuplicateDetectionResult::class, 'matched_doctor_id', 'id');
    }

    public function organizationRecommendations(): HasMany
    {
        return $this->hasMany(OrganizationRecommendation::class, 'doctor_id', 'id');
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class, 'doctor_id', 'id');
    }

    public function receptionistDoctorAccess(): HasMany
    {
        return $this->hasMany(ReceptionistDoctorAccess::class, 'doctor_id', 'id');
    }

    public function secondOpinionRequestsByOriginalDoctor(): HasMany
    {
        return $this->hasMany(SecondOpinionRequest::class, 'original_doctor_id', 'id');
    }

    public function secondOpinionRequestsByTargetDoctor(): HasMany
    {
        return $this->hasMany(SecondOpinionRequest::class, 'target_doctor_id', 'id');
    }

    public function videoSessions(): HasMany
    {
        return $this->hasMany(VideoSession::class, 'doctor_id', 'id');
    }

    public function breaks(): HasMany
    {
        return $this->hasMany(DoctorBreak::class, 'doctor_id', 'id');
    }
}
