<?php

namespace App\Console\Commands;

use App\Services\Auth\IdRecoveryService;
use Illuminate\Console\Command;

class PruneRecoveryTokens extends Command
{
    protected $signature = 'recovery:prune';
    protected $description = 'Delete expired ID-recovery tokens';

    public function handle(IdRecoveryService $svc): int
    {
        $this->info('Deleted: '.$svc->prune());

        return self::SUCCESS;
    }
}
