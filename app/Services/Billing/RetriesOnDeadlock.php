<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\DB;

/** Billing transactions take row locks; if the database picks one as a deadlock victim the whole transaction is safely retried (up to 3 attempts, only at the outermost level). */
trait RetriesOnDeadlock
{
    protected function tx(callable $fn): mixed
    {
        return DB::transaction($fn, 3);
    }
}
