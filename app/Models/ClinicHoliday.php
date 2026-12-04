<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `clinic_holidays` (added in Milestone 4). */
class ClinicHoliday extends Model
{
    protected $table = 'clinic_holidays';
    public $timestamps = false;
    protected $fillable = ['clinic_id', 'holiday_date', 'reason'];

    protected function casts(): array
    {
        return ['clinic_id' => 'integer', 'holiday_date' => 'date:Y-m-d'];
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'clinic_id', 'id');
    }
}
