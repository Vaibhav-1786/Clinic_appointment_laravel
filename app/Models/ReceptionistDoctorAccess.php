<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `receptionist_doctor_access` (original ClinicConnect schema). */
class ReceptionistDoctorAccess extends Model
{
    protected $table = 'receptionist_doctor_access';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'receptionist_id',
        'doctor_id'
    ];

    protected function casts(): array
    {
        return [
        'receptionist_id' => 'integer',
        'doctor_id' => 'integer',
        'created_at' => 'datetime',
        ];
    }

    public function receptionist(): BelongsTo
    {
        return $this->belongsTo(Receptionist::class, 'receptionist_id', 'id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }
}
