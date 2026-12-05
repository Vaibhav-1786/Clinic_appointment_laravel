<?php

namespace App\Console\Commands;

use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Console\Command;

/** Sends e-mails held back by quiet hours and retries failed ones when their back-off has passed. */
class ProcessNotificationDeliveries extends Command
{
    protected $signature = 'notifications:process';
    protected $description = 'Send deferred and retry failed notification e-mails';

    public function handle(NotificationDispatcher $dispatcher): int
    {
        $n = $dispatcher->processDue();
        $this->info("E-mails handed to the queue: {$n}");

        return self::SUCCESS;
    }
}
