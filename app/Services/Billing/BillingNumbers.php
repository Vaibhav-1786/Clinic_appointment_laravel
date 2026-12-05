<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\DB;

/**
 * Gap-free, collision-safe document numbers: INV-2026-000001, PAY-…, RCT-…, RFD-….
 * Uses the existing `id_counters` table with an atomic upsert (which row-locks the counter) inside the caller's transaction, so two simultaneous requests can never
 * receive the same number, and a rolled-back transaction does not burn one. The unique indexes on invoices/payments are the second line of defence.
 * MUST be called inside DB::transaction (the lock is released when that transaction ends).
 */
class BillingNumbers
{
    public function next(string $prefix, ?int $year = null): string
    {
        $year ??= (int) now(config('clinicconnect.timezone'))->format('Y');
        $key = strtolower($prefix).':'.$year;
        // ONE atomic upsert takes the row's exclusive lock immediately (no "shared lock, then upgrade" step, which deadlocks under load).
        // The first caller inserts 2 (it hands out 1); later callers add 1. The value read back under our own lock minus 1 is OUR number.
        DB::statement('INSERT INTO id_counters (counter_key, next_value) VALUES (?, 2) ON DUPLICATE KEY UPDATE next_value = next_value + 1', [$key]);
        $n = (int) DB::table('id_counters')->where('counter_key', $key)->lockForUpdate()->value('next_value') - 1;

        return sprintf('%s-%d-%06d', $prefix, $year, $n);
    }

    /** Next number that does not collide with an existing (possibly legacy) value in $table.$column. */
    public function nextFree(string $prefix, string $table, string $column): string
    {
        do {
            $n = $this->next($prefix);
        } while (DB::table($table)->where($column, $n)->exists());

        return $n;
    }
}
