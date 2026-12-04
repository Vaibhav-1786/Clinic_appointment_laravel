<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `doctor_breaks` (added in Milestone 4). */
class DoctorBreak extends Model
{
    protected $table = 'doctor_breaks';
    public $timestamps = false;
    protected $fillable = ['doctor_id', 'clinic_id', 'day_of_week', 'start_time', 'end_time', 'label'];

    protected function casts(): array
    {
        return ['doctor_id' => 'integer', 'clinic_id' => 'integer', 'day_of_week' => 'integer'];
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'id');
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'clinic_id', 'id');
    }
}
