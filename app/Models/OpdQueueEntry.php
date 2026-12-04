<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `opd_queue` (original ClinicConnect schema). */
class OpdQueueEntry extends Model
{
    protected $table = 'opd_queue';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'appointment_id',
        'patient_id',
        'walk_in_name',
        'walk_in_phone',
        'clinic_id',
        'doctor_id',
        'visit_type',
        'token_number',
        'check_in_time',
        'status',
        'priority',
        'consultation_started_at',
        'consultation_completed_at'
    ];

    // Milestone 8: status vocabulary is the legacy enum (no new status system).
    public const WAITING = 'Waiting';
    public const CALLED = 'Called';
    public const IN_CONSULTATION = 'In Consultation';
    public const COMPLETED = 'Completed';
    public const CANCELLED = 'Cancelled';
    public const NO_SHOW = 'No Show';
    public const SKIPPED = 'Skipped';
    public const ACTIVE = [self::WAITING, self::CALLED, self::IN_CONSULTATION];
    public const TERMINAL = [self::COMPLETED, self::CANCELLED, self::NO_SHOW];

    protected $hidden = ['token_number'];

    protected function casts(): array
    {
        return [
        'appointment_id' => 'integer',
        'patient_id' => 'integer',
        'clinic_id' => 'integer',
        'doctor_id' => 'integer',
        'token_number' => 'integer',
        'check_in_time' => 'datetime',
        'queue_date' => 'date:Y-m-d',
        'called_at' => 'datetime',
        'status_changed_at' => 'datetime',
        'late_minutes' => 'integer',
        'consultation_started_at' => 'datetime',
        'consultation_completed_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id', 'id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'clinic_id', 'id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(OpdQueueHistory::class, 'queue_id', 'id')->orderBy('id');
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    /** "007" - the number shown to patients (never a name). */
    public function tokenLabel(): string
    {
        return str_pad((string) $this->getRawOriginal('token_number'), 3, '0', STR_PAD_LEFT);
    }

    public function number(): int
    {
        return (int) $this->getRawOriginal('token_number');
    }

    public function priorityLabel(): string
    {
        return config('clinicconnect.opd.priorities.'.$this->priority, ucfirst((string) $this->priority));
    }

    /** Name to show staff: registered patient, otherwise the walk-in name. */
    public function displayName(): string
    {
        return $this->patient?->full_name ?? ($this->walk_in_name ?: 'Walk-in');
    }

}
