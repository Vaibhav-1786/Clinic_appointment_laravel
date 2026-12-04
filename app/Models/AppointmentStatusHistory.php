<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `appointment_status_history` (added in Milestone 4). Append-only: written by BookingService only. */
class AppointmentStatusHistory extends Model
{
    protected $table = 'appointment_status_history';
    public $timestamps = false;
    protected $guarded = ['*'];   // never mass-assigned; services use forceFill()

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'old_date' => 'date:Y-m-d', 'new_date' => 'date:Y-m-d'];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id', 'id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id', 'id');
    }
}
