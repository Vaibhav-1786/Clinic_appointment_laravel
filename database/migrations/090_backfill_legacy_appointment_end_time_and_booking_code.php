<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * DATA MIGRATION (touches existing rows, but ONLY fills the new NULL columns; nothing existing is changed):
 *  - end_time     := appointment_time + the doctor's CURRENT appointment_duration_minutes (default 15).
 *                    Original rows never stored a duration, so this is the best available value.
 *  - booking_code := 'APT-L' + zero-padded id (the 'L' marks legacy rows; new codes never start with 'APT-L').
 * BACK UP THE DATABASE BEFORE RUNNING THIS ON REAL DATA.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("UPDATE appointments a
            LEFT JOIN doctors d ON d.id = a.doctor_id
            SET a.end_time = ADDTIME(a.appointment_time, SEC_TO_TIME(COALESCE(d.appointment_duration_minutes, 15) * 60))
            WHERE a.end_time IS NULL");

        DB::statement("UPDATE appointments SET booking_code = CONCAT('APT-L', LPAD(id, 6, '0')) WHERE booking_code IS NULL");
    }

    public function down(): void
    {
        // Only the code marker is reversible; end_time cannot be told apart from values written by the app.
        DB::statement("UPDATE appointments SET booking_code = NULL WHERE booking_code LIKE 'APT-L%'");
    }
};
