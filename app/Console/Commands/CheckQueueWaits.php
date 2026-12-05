<?php

namespace App\Console\Commands;

use App\Models\OpdQueueEntry;
use App\Services\Appointments\ClinicTime;
use App\Services\Notifications\StaffNotifier;
use Illuminate\Console\Command;

/** Raises ONE long-wait alert per waiting token (deduplicated by the delivery UNIQUE key), and prunes old token counters. */
class CheckQueueWaits extends Command
{
    protected $signature = 'opd:check-waits';
    protected $description = 'Alert staff about tokens waiting too long today';

    public function handle(StaffNotifier $staff): int
    {
        $minutes = (int) config('clinicconnect.opd.long_wait_minutes', 60);
        $n = 0;
        OpdQueueEntry::query()->where('queue_date', ClinicTime::today()->toDateString())->where('status', 'Waiting')->where('check_in_time', '<=', now()->subMinutes($minutes))->get()->each(function ($e) use ($staff, $minutes, &$n) {
            $staff->longWait($e, $minutes);
            $n++;
        });
        \Illuminate\Support\Facades\DB::delete('DELETE FROM opd_token_counters WHERE queue_date < ?', [ClinicTime::today()->subDays(30)->toDateString()]);
        $this->info("Long-wait alerts: {$n}");

        return self::SUCCESS;
    }
}
