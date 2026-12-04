<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Table `doctor_day_locks` (added in Milestone 4): guard rows used only for SELECT ... FOR UPDATE. */
class DoctorDayLock extends Model
{
    protected $table = 'doctor_day_locks';
    protected $primaryKey = null;
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = ['*'];
}
