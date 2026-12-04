<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Table `appointments` (original ClinicConnect schema). */
class Appointment extends Model
{
    protected $table = 'appointments';
    protected $primaryKey = 'id';

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'request_id',
        'patient_id',
        'family_member_id',
        'doctor_id',
        'clinic_id',
        'appointment_date',
        'appointment_time',
        'reason',
        'consultation_mode',
        'end_time'
    ];

    protected function casts(): array
    {
        return [
        'reminder_sent_at' => 'datetime',
        'request_id' => 'integer',
        'patient_id' => 'integer',
        'family_member_id' => 'integer',
        'doctor_id' => 'integer',
        'clinic_id' => 'integer',
        'appointment_date' => 'date:Y-m-d',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(AppointmentRequest::class, 'request_id', 'id');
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

    public function familyMember(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'family_member_id', 'id');
    }

    public function careChecklistItems(): HasMany
    {
        return $this->hasMany(CareChecklistItem::class, 'appointment_id', 'id');
    }

    public function consultationNote(): HasOne
    {
        return $this->hasOne(ConsultationNote::class, 'appointment_id', 'id');
    }

    public function diagnoses(): HasMany
    {
        return $this->hasMany(Diagnosis::class, 'appointment_id', 'id');
    }

    public function followups(): HasMany
    {
        return $this->hasMany(Followup::class, 'appointment_id', 'id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'appointment_id', 'id');
    }

    public function opdQueue(): HasMany
    {
        return $this->hasMany(OpdQueueEntry::class, 'appointment_id', 'id');
    }

    public function patientMessages(): HasMany
    {
        return $this->hasMany(PatientMessage::class, 'appointment_id', 'id');
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class, 'appointment_id', 'id');
    }

    public function secondOpinionRequests(): HasMany
    {
        return $this->hasMany(SecondOpinionRequest::class, 'appointment_id', 'id');
    }

    public function soapNotes(): HasMany
    {
        return $this->hasMany(SoapNote::class, 'appointment_id', 'id');
    }

    public function videoSession(): HasOne
    {
        return $this->hasOne(VideoSession::class, 'appointment_id', 'id');
    }

    public function vitals(): HasMany
    {
        return $this->hasMany(Vital::class, 'appointment_id', 'id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(AppointmentStatusHistory::class, 'appointment_id', 'id')->orderBy('id');
    }

    /** Appointments that still hold their slot (same rule as the original: not CANCELLED / NO_SHOW). */
    public function scopeHoldingSlot($query)
    {
        return $query->whereNotIn('status', ['CANCELLED', 'NO_SHOW']);
    }
}
