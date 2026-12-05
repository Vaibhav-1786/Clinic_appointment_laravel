<?php

namespace App\Console\Commands;

use App\Services\Doctor\DoctorQrService;
use Illuminate\Console\Command;

/** Creates the missing QR profile of every eligible doctor. Idempotent; never changes an existing token. */
class EnsureDoctorQrProfiles extends Command
{
    protected $signature = 'doctors:ensure-qr';
    protected $description = 'Create the missing public QR profile for every active doctor';

    public function handle(DoctorQrService $qr): int
    {
        $this->info('QR profiles created: '.$qr->backfill());
        if ($qr->baseUrl() === null) {
            $this->warn('PUBLIC_BASE_URL / APP_URL is missing or invalid (https address without path required): QR codes cannot be displayed until it is fixed.');
        }

        return self::SUCCESS;
    }
}
