<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `care_checklist_items` (original ClinicConnect schema). */
class CareChecklistItem extends Model
{
    protected $table = 'care_checklist_items';
    protected $primaryKey = 'id';
    public const PENDING = 'pending';
    public const COMPLETED = 'completed';
    public const SKIPPED = 'skipped';
    public const STATUSES = [self::PENDING, self::COMPLETED, self::SKIPPED];
    public const CATEGORIES = ['lifestyle' => 'Lifestyle', 'medication' => 'Medication', 'follow_up' => 'Follow-up', 'warning_sign' => 'Warning sign', 'administrative' => 'Administrative', 'other' => 'Other'];

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'appointment_id',
        'patient_id',
        'doctor_id',
        'item_text',
        'category',
        'due_date',
        'is_done',
        'done_at'
    ];

    protected function casts(): array
    {
        return [
        'appointment_id' => 'integer',
        'patient_id' => 'integer',
        'doctor_id' => 'integer',
        'due_date' => 'date:Y-m-d',
        'is_done' => 'boolean',
        'status_changed_at' => 'datetime',
        'updated_at' => 'datetime',
        'done_at' => 'datetime',
        'created_at' => 'datetime',
        ];
    }

    public function events(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CareChecklistEvent::class, 'item_id')->orderBy('id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id', 'id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }
}
