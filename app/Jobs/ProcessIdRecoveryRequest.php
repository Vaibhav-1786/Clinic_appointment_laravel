<?php

namespace App\Jobs;

use App\Services\Auth\IdRecoveryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** The controller always enqueues exactly one of these, so response time does not reveal whether an account exists. */
class ProcessIdRecoveryRequest implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $purpose, public readonly string $email) {}

    public function handle(IdRecoveryService $svc): void
    {
        $svc->process($this->purpose, $this->email);
    }
}
