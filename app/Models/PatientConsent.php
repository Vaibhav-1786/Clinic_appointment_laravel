<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `patient_consents` (Milestone 10 consent vault). Status moves ACTIVE -> WITHDRAWN only; history lives in the append-only events table. */
class PatientConsent extends Model
{
    protected $table = 'patient_consents';
    protected $primaryKey = 'id';

    protected $fillable = ['patient_id', 'purpose', 'data_categories', 'recipient_type', 'recipient_doctor_id', 'recipient_clinic_id', 'second_opinion_request_id',
        'status', 'effective_at', 'expires_at', 'withdrawn_at', 'withdrawn_reason'];

    protected function casts(): array
    {
        return ['patient_id' => 'integer', 'recipient_doctor_id' => 'integer', 'recipient_clinic_id' => 'integer', 'second_opinion_request_id' => 'integer',
            'effective_at' => 'datetime', 'expires_at' => 'datetime', 'withdrawn_at' => 'datetime', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'recipient_doctor_id', 'id');
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'recipient_clinic_id', 'id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PatientConsentEvent::class, 'consent_id', 'id');
    }

    /** @return list<string> */
    public function categories(): array
    {
        return array_values(array_filter(explode(',', (string) $this->data_categories)));
    }

    public function isCurrentlyActive(?\DateTimeInterface $at = null): bool
    {
        $at ??= now();

        return $this->status === 'ACTIVE' && $this->effective_at <= $at && ($this->expires_at === null || $this->expires_at > $at);
    }

    /** The label shown to people: WITHDRAWN, EXPIRED, NOT YET EFFECTIVE or ACTIVE (EXPIRED is derived, never stored). */
    public function effectiveState(): string
    {
        if ($this->status === 'WITHDRAWN') {
            return 'WITHDRAWN';
        }
        if ($this->expires_at !== null && $this->expires_at <= now()) {
            return 'EXPIRED';
        }

        return $this->effective_at > now() ? 'PENDING_START' : 'ACTIVE';
    }
}
