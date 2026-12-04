<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `consultation_notes` (original ClinicConnect schema). */
class ConsultationNote extends Model
{
    protected $table = 'consultation_notes';
    protected $primaryKey = 'id';

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'appointment_id',
        'doctor_id',
        'patient_id',
        'chief_complaint',
        'examination',
        'assessment',
        'plan',
        'follow_up',
        'source',
        'template_id'
    ];

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SIGNED = 'signed';

    protected function casts(): array
    {
        return [
        'appointment_id' => 'integer',
        'doctor_id' => 'integer',
        'patient_id' => 'integer',
        'template_id' => 'integer',
        'signed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        ];
    }

    /** A signed note is immutable; corrections are appended as addenda. */
    protected static function booted(): void
    {
        static::updating(function (self $n) {
            if ($n->getOriginal('status') === self::STATUS_SIGNED) {
                throw new \App\Exceptions\ClinicalIntegrityException('A signed consultation note cannot be modified. Add an addendum instead.');
            }
        });
        static::deleting(function (self $n) {
            if ($n->status === self::STATUS_SIGNED) {
                throw new \App\Exceptions\ClinicalIntegrityException('A signed consultation note cannot be deleted.');
            }
        });
    }

    public function addenda(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ConsultationNoteAddendum::class, 'consultation_note_id', 'id');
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

    public function template(): BelongsTo
    {
        return $this->belongsTo(DoctorNoteTemplate::class, 'template_id', 'id');
    }
}
