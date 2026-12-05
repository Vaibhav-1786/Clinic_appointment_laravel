<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 9 — additive, reversible. The existing `doctor_applications.status`
 * enum (PENDING, UNDER_REVIEW, APPROVED, REJECTED) already covers the core
 * clinic+doctor onboarding lifecycle required by the Milestone 9 brief; we do
 * not introduce a conflicting status set. The one missing value — an explicit
 * "more information requested" state — is added to the SAME enum rather than
 * inventing a parallel status column, plus two nullable tracking columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE doctor_applications
            MODIFY status ENUM('PENDING','UNDER_REVIEW','APPROVED','REJECTED','MORE_INFORMATION_REQUIRED')
            NOT NULL DEFAULT 'PENDING'");

        Schema::table('doctor_applications', function ($table) {
            $table->timestamp('info_requested_at')->nullable()->after('reviewed_at');
            $table->string('info_requested_note', 500)->nullable()->after('info_requested_at');
        });
    }

    public function down(): void
    {
        // Refuse to narrow the enum (and drop the tracking columns) if any row
        // already uses the new status — narrowing would silently corrupt data.
        $inUse = DB::table('doctor_applications')->where('status', 'MORE_INFORMATION_REQUIRED')->exists();
        if ($inUse) {
            return;
        }

        Schema::table('doctor_applications', function ($table) {
            $table->dropColumn(['info_requested_at', 'info_requested_note']);
        });

        DB::statement("ALTER TABLE doctor_applications
            MODIFY status ENUM('PENDING','UNDER_REVIEW','APPROVED','REJECTED')
            NOT NULL DEFAULT 'PENDING'");
    }
};
