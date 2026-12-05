<?php

namespace App\Console\Commands;

use App\Services\Admin\AlertService;
use Illuminate\Console\Command;

/** Milestone 9: scheduled generation of admin alerts (pending applications/documents, expiring/expired documents). Idempotent — see AlertService::raise(). */
class GenerateAdminAlerts extends Command
{
    protected $signature = 'admin:generate-alerts';
    protected $description = 'Generate admin alerts for pending applications/documents and document expiry';

    public function handle(AlertService $alerts): int
    {
        $count = $alerts->generateOperationalAlerts();
        $this->info("{$count} new alert(s) generated.");

        return self::SUCCESS;
    }
}
