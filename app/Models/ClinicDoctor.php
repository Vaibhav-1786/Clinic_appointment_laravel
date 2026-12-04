<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `clinic_doctors` (original ClinicConnect schema). */
class ClinicDoctor extends Model
{
    protected $table = 'clinic_doctors';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'clinic_id',
        'doctor_id',
        'status'
    ];

    protected function casts(): array
    {
        return [
        'clinic_id' => 'integer',
        'doctor_id' => 'integer',
        'created_at' => 'datetime',
        ];
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'clinic_id', 'id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }
}
