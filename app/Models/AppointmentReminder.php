<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `appointment_reminders` (Milestone 8). One row per appointment and kind; ESCALATION rows are also the follow-up task. */
class AppointmentReminder extends Model
{
    protected $table = 'appointment_reminders';
    protected $guarded = ['*'];     // written only by ReminderService (forceFill)

    public const CONFIRMATION = 'CONFIRMATION';
    public const UPCOMING = 'UPCOMING';
    public const ESCALATION = 'ESCALATION';

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'sent_at' => 'datetime', 'acknowledged_at' => 'datetime', 'resolved_at' => 'datetime', 'appointment_id' => 'integer', 'clinic_id' => 'integer', 'patient_id' => 'integer'];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
