<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table `prescriptions` (original ClinicConnect schema). */
class Prescription extends Model
{
    protected $table = 'prescriptions';
    protected $primaryKey = 'id';

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'appointment_id',
        'doctor_id',
        'patient_id',
        'clinic_id',
        'diagnosis_text',
        'notes',
        'prescription_date'
    ];

    protected function casts(): array
    {
        return [
        'appointment_id' => 'integer',
        'doctor_id' => 'integer',
        'patient_id' => 'integer',
        'clinic_id' => 'integer',
        'prescription_date' => 'date:Y-m-d',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'finalized_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'finalized_by_user_id' => 'integer',
        'interaction_snapshot' => 'array',
        ];
    }

    public const STATUS_DRAFT = 'draft';
    public const STATUS_FINALIZED = 'finalized';
    public const STATUS_CANCELLED = 'cancelled';

    /**
     * Integrity guard (defence in depth; PrescriptionService is the supported path). Once a prescription leaves
     * 'draft' its content can never change: the only permitted edit is finalized -> cancelled (with a reason).
     */
    protected static function booted(): void
    {
        static::updating(function (self $p) {
            $was = $p->getOriginal('status');
            if ($was === self::STATUS_DRAFT) {
                return;
            }
            $allowed = ['status', 'cancelled_at', 'cancel_reason', 'updated_at'];
            $illegal = array_diff(array_keys($p->getDirty()), $allowed);
            if ($illegal || $was === self::STATUS_CANCELLED || ($p->isDirty('status') && ! ($was === self::STATUS_FINALIZED && $p->status === self::STATUS_CANCELLED))) {
                throw new \App\Exceptions\ClinicalIntegrityException('A finalized prescription cannot be modified. Cancel it and issue a new one.');
            }
        });
        static::deleting(function (self $p) {
            if ($p->status !== self::STATUS_DRAFT) {
                throw new \App\Exceptions\ClinicalIntegrityException('Only a draft prescription can be deleted.');
            }
        });
    }

    public function prescriptionItems(): HasMany
    {
        return $this->hasMany(PrescriptionItem::class, 'prescription_id', 'id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id', 'id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'clinic_id', 'id');
    }

    public function secondOpinionRequests(): HasMany
    {
        return $this->hasMany(SecondOpinionRequest::class, 'prescription_id', 'id');
    }
}
