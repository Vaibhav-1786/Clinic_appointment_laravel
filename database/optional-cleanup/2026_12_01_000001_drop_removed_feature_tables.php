<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * OPTIONAL, NOT ACTIVE. This file lives OUTSIDE database/migrations on purpose, so `php artisan migrate` never runs it.
 *
 * Drops the tables that belonged exclusively to the removed features: Feedback, Lab Management, Vaccination, Patient Triage,
 * Appointment Forecasting, Recurring Appointments and No-show Risk. To use it on an existing installation:
 *   1. back up the database;  2. get explicit sign-off;  3. copy this file into database/migrations;  4. php artisan migrate --pretend  5. php artisan migrate
 *
 * Safety design:
 *  - Only tables with NO inbound foreign key from a retained table are listed (verified against migrations 001-134).
 *  - `medicine_reminder_logs` and `medicine_reminder_schedules` are deliberately NOT dropped: reminder_escalation_tasks (appointment
 *    reminder escalation, a retained feature) still has a foreign key to medicine_reminder_logs.
 *  - Refuses to run while any listed table still holds rows, unless CLEANUP_ALLOW_DATA_LOSS=true is set for that single run.
 *  - Never touches patients, doctors, clinics, appointments, financial tables or triggers. down() cannot restore dropped data.
 */
return new class extends Migration
{
    /** Child tables first. */
    private const TABLES = [
        'lab_reports', 'lab_orders', 'lab_tests', 'vaccinations', 'patient_triage', 'feedback', 'appointment_forecasts',
        'recurring_appointment_occurrences', 'recurring_appointment_plans', 'no_show_risk_snapshots',
    ];

    public function up(): void
    {
        $withData = [];
        foreach (self::TABLES as $t) {
            if (Schema::hasTable($t) && DB::table($t)->exists()) {
                $withData[] = $t;
            }
        }
        if ($withData !== [] && ! filter_var(env('CLEANUP_ALLOW_DATA_LOSS', false), FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException('Refusing to drop tables that still contain rows: '.implode(', ', $withData).'. Export them first, then re-run with CLEANUP_ALLOW_DATA_LOSS=true.');
        }
        foreach (self::TABLES as $t) {
            Schema::dropIfExists($t);
        }
    }

    public function down(): void
    {
        // Intentionally empty: dropped tables and data cannot be restored from here. Restore from the pre-cleanup backup, or re-run the
        // original migrations (005, 008, 056, 060, 061, 064, 072, 073, 080, 110) on a fresh database.
    }
};
