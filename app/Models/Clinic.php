<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `clinics` (original ClinicConnect schema). */
class Clinic extends Model
{
    protected $table = 'clinics';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'clinic_code',
        'name',
        'type',
        'org_type',
        'address',
        'pincode',
        'map_location',
        'latitude',
        'longitude',
        'state_id',
        'city_id',
        'area_id',
        'area_name',
        'contact_number',
        'emergency_contact',
        'email',
        'website',
        'opening_time',
        'closing_time',
        'working_days',
        'emergency_service',
        'consultation_rooms',
        'beds',
        'facilities',
        'about',
        'status',
        'approval_status',
        'created_by_admin_id',
        'approved_at',
        'rejection_reason'
    ];

    protected function casts(): array
    {
        return [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'state_id' => 'integer',
        'city_id' => 'integer',
        'area_id' => 'integer',
        'emergency_service' => 'boolean',
        'requires_receptionist' => 'boolean',
        'receptionist_setting_changed_at' => 'datetime',
        'consultation_rooms' => 'integer',
        'beds' => 'integer',
        'created_by_admin_id' => 'integer',
        'approved_at' => 'datetime',
        'created_at' => 'datetime',
        ];
    }

    /** Doctor-managed clinic = no receptionist workflow (clinics.requires_receptionist = false). Existing rows default to true. */
    public function isDoctorManaged(): bool
    {
        return ! (bool) ($this->attributes['requires_receptionist'] ?? true);
    }

    /**
     * Text Area filter (case-insensitive "contains", wildcards escaped). Matches the free-text area_name and, only for
     * rows that have no text, the legacy Area name, so old and new clinics are both found.
     */
    public function scopeAreaLike(Builder $query, string $term): Builder
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';

        return $query->where(fn (Builder $w) => $w->where('area_name', 'like', $like)
            ->orWhere(fn (Builder $x) => $x->where(fn (Builder $n) => $n->whereNull('area_name')->orWhere('area_name', ''))
                ->whereHas('area', fn ($a) => $a->where('name', 'like', $like))));
    }

    public function appointmentRequests(): HasMany
    {
        return $this->hasMany(AppointmentRequest::class, 'clinic_id', 'id');
    }

    public function appointmentWaitlist(): HasMany
    {
        return $this->hasMany(AppointmentWaitlistEntry::class, 'clinic_id', 'id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'clinic_id', 'id');
    }

    public function clinicCapacitySnapshots(): HasMany
    {
        return $this->hasMany(ClinicCapacitySnapshot::class, 'clinic_id', 'id');
    }

    public function clinicDoctors(): HasMany
    {
        return $this->hasMany(ClinicDoctor::class, 'clinic_id', 'id');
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

    public function doctorApplicationsByExistingClinic(): HasMany
    {
        return $this->hasMany(DoctorApplication::class, 'existing_clinic_id', 'id');
    }

    public function doctorApplicationsByResultingClinic(): HasMany
    {
        return $this->hasMany(DoctorApplication::class, 'resulting_clinic_id', 'id');
    }

    public function doctorAvailability(): HasMany
    {
        return $this->hasMany(DoctorAvailability::class, 'clinic_id', 'id');
    }

    public function doctorNoteTemplates(): HasMany
    {
        return $this->hasMany(DoctorNoteTemplate::class, 'clinic_id', 'id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'clinic_id', 'id');
    }

    public function organizationRecommendations(): HasMany
    {
        return $this->hasMany(OrganizationRecommendation::class, 'clinic_id', 'id');
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class, 'clinic_id', 'id');
    }

    public function reminderEscalationTasks(): HasMany
    {
        return $this->hasMany(ReminderEscalationTask::class, 'clinic_id', 'id');
    }

    public function sosAlerts(): HasMany
    {
        return $this->hasMany(SosAlert::class, 'clinic_id', 'id');
    }

    public function staffMembers(): HasMany
    {
        return $this->hasMany(StaffMember::class, 'clinic_id', 'id');
    }

    public function videoSessions(): HasMany
    {
        return $this->hasMany(VideoSession::class, 'clinic_id', 'id');
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(ClinicHoliday::class, 'clinic_id', 'id');
    }
}
