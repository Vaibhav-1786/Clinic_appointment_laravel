<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 6 (additive): structured vitals. The original columns (blood_pressure free text, pulse, temperature_f,
 * blood_sugar, weight_kg, spo2) are kept untouched; systolic/diastolic are stored in addition so values can be
 * range-checked and trended. Existing rows keep NULL in the new columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vitals', function (Blueprint $table) {
            $table->smallInteger('systolic')->nullable()->after('blood_pressure');
            $table->smallInteger('diastolic')->nullable()->after('systolic');
            $table->decimal('height_cm', 5, 1)->nullable()->after('weight_kg');
            $table->smallInteger('respiratory_rate')->nullable()->after('spo2');
            $table->string('notes', 255)->nullable()->after('respiratory_rate');
            $table->string('recorded_by_role', 20)->nullable()->after('recorded_by');
            $table->index(['patient_id', 'recorded_at'], 'idx_vitals_patient_time');
        });
    }

    public function down(): void
    {
        Schema::table('vitals', function (Blueprint $table) {
            $table->dropIndex('idx_vitals_patient_time');
            $table->dropColumn(['systolic', 'diastolic', 'height_cm', 'respiratory_rate', 'notes', 'recorded_by_role']);
        });
    }
};
