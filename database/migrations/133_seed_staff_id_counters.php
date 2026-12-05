<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the existing `id_counters` table (migration 007, also used by billing numbers) with one counter per staff
 * identifier family, starting after the highest code already issued. CredentialGenerator then never has to create a
 * counter row under concurrent load. Additive and idempotent (INSERT IGNORE); no schema change.
 * down() removes only the three rows this migration owns.
 */
return new class extends Migration
{
    private const FAMILIES = [
        'staff:doc' => ['doctors', 'doctor_code', 'DOC-'],
        'staff:cln' => ['clinics', 'clinic_code', 'CLN-'],
        'staff:rec' => ['receptionists', 'receptionist_code', 'REC-'],
    ];

    public function up(): void
    {
        foreach (self::FAMILIES as $key => [$table, $column, $prefix]) {
            $last = DB::table($table)->where($column, 'like', $prefix.'%')
                ->orderByRaw("LENGTH($column) DESC")->orderByDesc($column)->value($column);
            DB::table('id_counters')->insertOrIgnore(['counter_key' => $key, 'next_value' => ($last ? (int) substr($last, strlen($prefix)) : 0) + 1]);
        }
    }

    public function down(): void
    {
        DB::table('id_counters')->whereIn('counter_key', array_keys(self::FAMILIES))->delete();
    }
};
