<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive, clinic-level workflow switch ("Does your clinic require a receptionist?").
 *
 * true  (default) = receptionist workflow, exactly as before. Every existing clinic therefore keeps its current behaviour.
 * false           = doctor-managed clinic: receptionist login / creation / assignment are refused for THIS clinic only and
 *                   the doctors of the clinic perform the front-desk tasks themselves.
 *
 * No receptionist table or column is touched and no row is deleted: flipping the flag never removes data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinics', function (Blueprint $table) {
            $table->boolean('requires_receptionist')->default(true);
            $table->timestamp('receptionist_setting_changed_at')->nullable();
            $table->integer('receptionist_setting_changed_by_user_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clinics', function (Blueprint $table) {
            $table->dropColumn(['requires_receptionist', 'receptionist_setting_changed_at', 'receptionist_setting_changed_by_user_id']);
        });
    }
};
