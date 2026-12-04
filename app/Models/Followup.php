<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `followups` (original ClinicConnect schema). */
class Followup extends Model
{
    protected $table = 'followups';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'appointment_id',
        'patient_id',
        'doctor_id',
        'followup_date',
        'reason',
        'notes',
        'status'
    ];

    protected function casts(): array
    {
        return [
        'appointment_id' => 'integer',
        'patient_id' => 'integer',
        'doctor_id' => 'integer',
        'followup_date' => 'date:Y-m-d',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id', 'id');
    }
}
