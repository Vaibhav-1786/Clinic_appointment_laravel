<?php

namespace App\Services\Identity;

use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Receptionist;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * System-generated staff identifiers and first-login passwords.
 *
 * Format matches the existing demo data: DOC-000001, REC-000001, CLN-000001. Every code is checked
 * against the table first; the UNIQUE index on each code column remains the final guarantee.
 */
class CredentialGenerator
{
    public function doctorCode(): string
    {
        return $this->next(Doctor::class, 'doctor_code', 'DOC-');
    }

    public function receptionistCode(): string
    {
        return $this->next(Receptionist::class, 'receptionist_code', 'REC-');
    }

    public function clinicCode(): string
    {
        return $this->next(Clinic::class, 'clinic_code', 'CLN-');
    }

    /**
     * @deprecated Onboarding no longer generates or shows passwords (users set their own via a one-time link).
     * Kept only for backwards compatibility; nothing in the application calls it.
     * 12 characters, at least one lower, upper, digit and symbol; no look-alike characters.
     */
    public function password(int $length = 12): string
    {
        $sets = ['abcdefghijkmnpqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '@#$%&*?'];
        $chars = [];
        foreach ($sets as $set) {
            $chars[] = $set[random_int(0, strlen($set) - 1)];
        }
        $all = implode('', $sets);
        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {          // Fisher-Yates with a CSPRNG
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    /**
     * Concurrency-safe: the per-prefix counter row is locked (SELECT ... FOR UPDATE) for the rest of the surrounding
     * transaction, so concurrent callers are serialised and receive distinct numbers. The counter is seeded from the
     * highest existing code the first time, and the exists() loop skips any manually-created gap. The UNIQUE index on
     * the code column remains the last line of defence.
     *
     * @param class-string<Model> $model
     */
    private function next(string $model, string $column, string $prefix): string
    {
        return DB::transaction(function () use ($model, $column, $prefix) {
            $key = 'staff:'.strtolower(rtrim($prefix, '-'));   // distinct from BillingNumbers' "<prefix>:<year>" keys in the same table

            // Seed value = highest existing code + 1, computed only while the counter row does not exist yet.
            $seed = 1;
            if (! DB::table('id_counters')->where('counter_key', $key)->exists()) {
                $last = $model::query()->where($column, 'like', $prefix.'%')
                    ->orderByRaw("LENGTH($column) DESC")->orderByDesc($column)->value($column);
                $seed = ($last ? (int) substr($last, strlen($prefix)) : 0) + 1;
            }

            // ONE atomic upsert takes the row's EXCLUSIVE lock immediately (same technique as BillingNumbers): an
            // insert-ignore followed by SELECT ... FOR UPDATE would deadlock when several first callers race. If the row
            // already exists the update is a no-op that still locks it, so concurrent callers simply queue here until commit.
            DB::statement('INSERT INTO id_counters (counter_key, next_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE next_value = next_value', [$key, $seed]);
            $n = (int) DB::table('id_counters')->where('counter_key', $key)->lockForUpdate()->value('next_value');
            do {
                $code = $prefix.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
                $n++;
            } while ($model::query()->where($column, $code)->exists());
            DB::table('id_counters')->where('counter_key', $key)->update(['next_value' => $n]);

            return $code;
        });
    }
}
