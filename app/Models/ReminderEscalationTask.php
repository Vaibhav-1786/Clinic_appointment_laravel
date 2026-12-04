<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `reminder_escalation_tasks` (original ClinicConnect schema). */
class ReminderEscalationTask extends Model
{
    protected $table = 'reminder_escalation_tasks';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'reminder_log_id',
        'patient_id',
        'clinic_id',
        'reason',
        'status',
        'resolved_at'
    ];

    protected function casts(): array
    {
        return [
        'reminder_log_id' => 'integer',
        'patient_id' => 'integer',
        'clinic_id' => 'integer',
        'created_at' => 'datetime',
        'resolved_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'id');
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'clinic_id', 'id');
    }
}
