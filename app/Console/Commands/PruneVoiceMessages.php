<?php

namespace App\Console\Commands;

use App\Services\PatientExtras\VoiceMessageService;
use Illuminate\Console\Command;

/** Milestone 10 retention rule for voice recordings (config clinicconnect.patient_extras.voice_retention_days). */
class PruneVoiceMessages extends Command
{
    protected $signature = 'voice:prune';
    protected $description = 'Delete voice recordings older than the retention period';

    public function handle(VoiceMessageService $svc): int
    {
        $this->info('Deleted: '.$svc->prune());

        return self::SUCCESS;
    }
}
