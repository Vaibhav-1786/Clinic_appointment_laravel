<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Milestone 11 (additive): the existing video_sessions table gains end metadata. No existing column is changed or removed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_sessions', function (Blueprint $table) {
            $table->string('end_reason', 20)->nullable()->after('ended_at');        // doctor_ended | expired | cancelled
            $table->string('ended_by_role', 10)->nullable()->after('end_reason');
            $table->index(['status', 'created_at'], 'idx_video_status_created');
        });
    }

    public function down(): void
    {
        Schema::table('video_sessions', function (Blueprint $table) {
            $table->dropIndex('idx_video_status_created');
            $table->dropColumn(['end_reason', 'ended_by_role']);
        });
    }
};
