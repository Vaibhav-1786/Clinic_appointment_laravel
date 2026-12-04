<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `clinic_capacity_snapshots` (original ClinicConnect schema). */
class ClinicCapacitySnapshot extends Model
{
    protected $table = 'clinic_capacity_snapshots';
    protected $primaryKey = 'id';
    const UPDATED_AT = null;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'clinic_id',
        'snapshot_date',
        'doctor_count',
        'department_count',
        'appointments_count',
        'available_slots',
        'utilization_pct',
        'capacity_level'
    ];

    protected function casts(): array
    {
        return [
        'clinic_id' => 'integer',
        'snapshot_date' => 'date:Y-m-d',
        'doctor_count' => 'integer',
        'department_count' => 'integer',
        'appointments_count' => 'integer',
        'available_slots' => 'integer',
        'utilization_pct' => 'decimal:2',
        'created_at' => 'datetime',
        ];
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'clinic_id', 'id');
    }
}
