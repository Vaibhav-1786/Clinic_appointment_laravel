<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 8 (additive): turns the legacy `opd_queue` table into the OPD token store.
 *
 *  - queue_date               the calendar day the token belongs to (backfilled from check_in_time). Token numbers restart every day.
 *  - UNIQUE (clinic_id, doctor_id, queue_date, token_number)  no two tokens can ever share a number for a doctor/day/clinic.
 *  - active_key + UNIQUE      at most ONE active (Waiting/Called/In Consultation) entry per appointment, and per registered
 *                             walk-in patient/doctor/day. The service sets it on creation and clears it on every terminal status.
 *  - priority enum extended   adds follow_up and special_assistance (the legacy values normal/priority/urgent are untouched).
 *  - audit/context columns    visit_reason, priority_reason, late_minutes, called_at, status_changed_at, created_by_user_id.
 *
 * Legacy rows are never rewritten except for the new queue_date/active_key backfill. If legacy data already contains duplicate
 * token numbers for one clinic/doctor/day the migration STOPS with an explanation instead of renumbering patient tokens.
 *
 * Rollback: drops the added columns/indexes. The priority enum is only narrowed back when no row uses the two new values
 * (otherwise it is left extended so no data is lost).
 */
return new class extends Migration
{
    private const ACTIVE = "('Waiting','Called','In Consultation')";

    public function up(): void
    {
        // Check BEFORE changing anything, so a refused run leaves the table exactly as it was and can simply be re-run after the data is fixed.
        $dupes = DB::select('SELECT clinic_id, doctor_id, COALESCE(DATE(check_in_time), CURDATE()) AS queue_date, token_number, COUNT(*) c FROM opd_queue GROUP BY clinic_id, doctor_id, COALESCE(DATE(check_in_time), CURDATE()), token_number HAVING c > 1 LIMIT 5');
        if ($dupes !== []) {
            throw new RuntimeException('opd_queue already contains duplicate token numbers for the same clinic/doctor/day (e.g. '.json_encode($dupes[0]).'). Resolve them manually (never renumber issued tokens silently), then re-run the migration. Nothing was changed.');
        }

        Schema::table('opd_queue', function (Blueprint $t) {
            $t->date('queue_date')->nullable()->after('token_number');
            $t->string('visit_reason', 255)->nullable()->after('priority');
            $t->string('priority_reason', 255)->nullable()->after('visit_reason');
            $t->unsignedSmallInteger('late_minutes')->nullable()->after('priority_reason');
            $t->timestamp('called_at')->nullable()->after('consultation_completed_at');
            $t->timestamp('status_changed_at')->nullable()->after('called_at');
            $t->integer('created_by_user_id')->nullable()->after('status_changed_at');
            $t->string('active_key', 60)->nullable()->after('created_by_user_id');
        });

        DB::statement('UPDATE opd_queue SET queue_date = COALESCE(DATE(check_in_time), CURDATE()) WHERE queue_date IS NULL');

        DB::statement('ALTER TABLE opd_queue MODIFY queue_date DATE NOT NULL');
        DB::statement("ALTER TABLE opd_queue MODIFY priority ENUM('normal','priority','urgent','follow_up','special_assistance') NOT NULL DEFAULT 'normal'");

        // One active entry per appointment (legacy duplicates: only the lowest id keeps the key).
        DB::statement("UPDATE opd_queue q JOIN (SELECT MIN(id) AS keep_id FROM opd_queue WHERE appointment_id IS NOT NULL AND status IN ".self::ACTIVE." GROUP BY appointment_id) k ON q.id = k.keep_id
            SET q.active_key = CONCAT('A', q.appointment_id)");

        Schema::table('opd_queue', function (Blueprint $t) {
            $t->unique(['clinic_id', 'doctor_id', 'queue_date', 'token_number'], 'uq_opd_token');
            $t->unique('active_key', 'uq_opd_active');
            $t->index(['clinic_id', 'queue_date', 'status'], 'idx_opd_clinic_day');
            $t->index(['doctor_id', 'queue_date', 'status'], 'idx_opd_doctor_day');
        });
    }

    public function down(): void
    {
        Schema::table('opd_queue', function (Blueprint $t) {
            $t->dropIndex('idx_opd_doctor_day');
            $t->dropIndex('idx_opd_clinic_day');
            $t->dropUnique('uq_opd_active');
            $t->dropUnique('uq_opd_token');
        });
        Schema::table('opd_queue', function (Blueprint $t) {
            $t->dropColumn(['queue_date', 'visit_reason', 'priority_reason', 'late_minutes', 'called_at', 'status_changed_at', 'created_by_user_id', 'active_key']);
        });
        if (DB::table('opd_queue')->whereIn('priority', ['follow_up', 'special_assistance'])->doesntExist()) {
            DB::statement("ALTER TABLE opd_queue MODIFY priority ENUM('normal','priority','urgent') NOT NULL DEFAULT 'normal'");
        }
    }
};
