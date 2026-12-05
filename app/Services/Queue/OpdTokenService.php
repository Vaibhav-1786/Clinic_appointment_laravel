<?php

namespace App\Services\Queue;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Concurrency-safe token numbers, per clinic + doctor + calendar day.
 *
 *   INSERT IGNORE counter row (0)  ->  SELECT ... FOR UPDATE  ->  UPDATE last_number = last_number + 1
 *
 * all inside the caller's transaction. The row always exists before it is locked (no gap-lock surprises) and the lock is held until the
 * issuing transaction ends, so two requests can never receive the same number, and a rolled-back issue does not burn a number.
 * Never MAX(token_number)+1. UNIQUE (clinic_id, doctor_id, queue_date, token_number) on opd_queue is the second line of defence.
 * A new day starts a new counter row, which is the "daily reset".
 */
class OpdTokenService
{
    public function next(int $clinicId, int $doctorId, string $date): int
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('A token number must be issued inside a transaction.');
        }
        DB::insert('INSERT IGNORE INTO opd_token_counters (clinic_id, doctor_id, queue_date, last_number, updated_at) VALUES (?, ?, ?, 0, NOW())', [$clinicId, $doctorId, $date]);
        $row = DB::selectOne('SELECT last_number FROM opd_token_counters WHERE clinic_id = ? AND doctor_id = ? AND queue_date = ? FOR UPDATE', [$clinicId, $doctorId, $date]);
        $n = (int) $row->last_number + 1;
        DB::update('UPDATE opd_token_counters SET last_number = ?, updated_at = NOW() WHERE clinic_id = ? AND doctor_id = ? AND queue_date = ?', [$n, $clinicId, $doctorId, $date]);

        return $n;
    }
}
