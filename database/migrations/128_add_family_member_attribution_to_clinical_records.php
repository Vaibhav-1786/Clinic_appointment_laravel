<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M6 completion — family-member clinical attribution (HIGH RISK, additive + backfill).
 * `patient_id` keeps meaning "the ACCOUNT"; the new nullable `family_member_id` says WHO received care (NULL = the account holder).
 * Backfill copies family_member_id from the record's own appointment, so history is attributed exactly as it was booked.
 * FKs are RESTRICT (never SET NULL: that would silently re-attribute a relative's record to the account holder).
 * Rollback only drops the new column/indexes; it never deletes clinical rows.
 */
return new class extends Migration
{
    private const TABLES = ['vitals', 'diagnoses', 'prescriptions', 'consultation_notes', 'care_checklist_items'];

    public function up(): void
    {
        foreach (self::TABLES as $t) {
            Schema::table($t, function (Blueprint $table) use ($t) {
                $table->integer('family_member_id')->nullable();
                $table->index(['patient_id', 'family_member_id'], "idx_{$t}_subject");
                $table->foreign('family_member_id', "fk_{$t}_family")->references('id')->on('family_members')->restrictOnDelete();
            });
            DB::statement("UPDATE {$t} r JOIN appointments a ON a.id = r.appointment_id SET r.family_member_id = a.family_member_id WHERE r.family_member_id IS NULL AND a.family_member_id IS NOT NULL");
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $t) {
            Schema::table($t, function (Blueprint $table) use ($t) {
                $table->dropForeign("fk_{$t}_family");
                $table->dropIndex("idx_{$t}_subject");
                $table->dropColumn('family_member_id');
            });
        }
    }
};
