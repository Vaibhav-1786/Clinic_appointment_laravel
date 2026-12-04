<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `patient_messages` (original ClinicConnect schema). */
class PatientMessage extends Model
{
    protected $table = 'patient_messages';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'appointment_id',
        'sender_role',
        'sender_id',
        'message',
        'message_type',
        'audio_path',
        'is_read',
        'audio_mime',
        'audio_size',
        'audio_duration_seconds',
        'audio_deleted_at'
    ];

    protected function casts(): array
    {
        return [
        'audio_deleted_at' => 'datetime',
        'appointment_id' => 'integer',
        'sender_id' => 'integer',
        'is_read' => 'boolean',
        'created_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id', 'id');
    }
}
