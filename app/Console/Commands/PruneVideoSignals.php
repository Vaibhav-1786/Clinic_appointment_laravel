<?php

namespace App\Console\Commands;

use App\Services\Video\VideoCallService;
use Illuminate\Console\Command;

class PruneVideoSignals extends Command
{
    protected $signature = 'video:prune';
    protected $description = 'Delete old WebRTC signalling rows and close abandoned video sessions';

    public function handle(VideoCallService $svc): int
    {
        $this->info('Affected: '.$svc->prune());

        return self::SUCCESS;
    }
}
