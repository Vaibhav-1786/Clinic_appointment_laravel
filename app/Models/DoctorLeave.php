<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `doctor_leaves` (original ClinicConnect schema). */
class DoctorLeave extends Model
{
    protected $table = 'doctor_leaves';
    protected $primaryKey = 'id';
    public $timestamps = false;

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'doctor_id',
        'leave_date',
        'reason'
    ];

    protected function casts(): array
    {
        return [
        'doctor_id' => 'integer',
        'leave_date' => 'date:Y-m-d',
        ];
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }
}
