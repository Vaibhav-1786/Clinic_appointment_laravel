<?php

namespace App\Console\Commands;

use App\Services\PatientExtras\InsuranceDocumentService;
use Illuminate\Console\Command;

/** Milestone 10: tells patients when an insurance document is about to expire or has expired (once per document and state). */
class NotifyInsuranceDocumentExpiry extends Command
{
    protected $signature = 'insurance-docs:notify-expiry';
    protected $description = 'Notify patients about expiring insurance documents';

    public function handle(InsuranceDocumentService $svc): int
    {
        $this->info('Notified: '.$svc->notifyExpiries());

        return self::SUCCESS;
    }
}
