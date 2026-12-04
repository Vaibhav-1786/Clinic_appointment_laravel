<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `patients` (original ClinicConnect schema). */
class Patient extends Model
{
    protected $table = 'patients';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'user_id',
        'patient_code',
        'full_name',
        'dob',
        'gender',
        'address',
        'state_id',
        'city_id',
        'area_id',
        'area_name',
        'blood_group',
        'allergies',
        'emergency_contact',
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
        'created_at' => 'datetime',
        ];
    }

    public function appointmentRequests(): HasMany
    {
        return $this->hasMany(AppointmentRequest::class, 'patient_id', 'id');
    }

    public function appointmentWaitlist(): HasMany
    {
        return $this->hasMany(AppointmentWaitlistEntry::class, 'patient_id', 'id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'patient_id', 'id');
    }

    public function careChecklistItems(): HasMany
    {
        return $this->hasMany(CareChecklistItem::class, 'patient_id', 'id');
    }

    public function consentDocuments(): HasMany
    {
        return $this->hasMany(ConsentDocument::class, 'patient_id', 'id');
    }

    public function consultationNotes(): HasMany
    {
        return $this->hasMany(ConsultationNote::class, 'patient_id', 'id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'patient_id', 'id');
    }

    public function familyMembers(): HasMany
    {
        return $this->hasMany(FamilyMember::class, 'patient_id', 'id');
    }

    public function insuranceProfiles(): HasMany
    {
        return $this->hasMany(InsuranceProfile::class, 'patient_id', 'id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'patient_id', 'id');
    }

    public function opdQueue(): HasMany
    {
        return $this->hasMany(OpdQueueEntry::class, 'patient_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class, 'state_id', 'id');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_id', 'id');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id', 'id');
    }

    /** Area to display: the free-text area_name first, the legacy Area relation (eager-load `area`) as fallback. */
    public function getAreaLabelAttribute(): ?string
    {
        $name = trim((string) $this->area_name);

        return $name !== '' ? $name : ($this->area?->name);
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class, 'patient_id', 'id');
    }

    public function reminderEscalationTasks(): HasMany
    {
        return $this->hasMany(ReminderEscalationTask::class, 'patient_id', 'id');
    }

    public function secondOpinionRequests(): HasMany
    {
        return $this->hasMany(SecondOpinionRequest::class, 'patient_id', 'id');
    }

    public function sosAlerts(): HasMany
    {
        return $this->hasMany(SosAlert::class, 'patient_id', 'id');
    }

    public function videoSessions(): HasMany
    {
        return $this->hasMany(VideoSession::class, 'patient_id', 'id');
    }

    public function vitals(): HasMany
    {
        return $this->hasMany(Vital::class, 'patient_id', 'id');
    }
}
