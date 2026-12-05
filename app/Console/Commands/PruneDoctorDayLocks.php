<?php

namespace App\Console\Commands;

use App\Services\Appointments\ClinicTime;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Guard rows (doctor_day_locks) carry no data; rows for past days can be removed. */
class PruneDoctorDayLocks extends Command
{
    protected $signature = 'appointments:prune-locks';
    protected $description = 'Delete booking guard rows for days that are over';

    public function handle(): int
    {
        $n = DB::table('doctor_day_locks')->where('lock_date', '<', ClinicTime::today()->subDay()->toDateString())->delete();
        $this->info("Removed {$n} guard row(s).");

        return self::SUCCESS;
    }
}
