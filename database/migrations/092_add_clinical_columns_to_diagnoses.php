<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Milestone 6 (additive): optional ICD-10 style code, primary flag and update time on diagnoses. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('diagnoses', function (Blueprint $table) {
            $table->string('icd_code', 20)->nullable()->after('diagnosis_text');
            $table->boolean('is_primary')->default(false)->after('icd_code');
            $table->timestamp('updated_at')->nullable()->after('created_at');
            $table->index('patient_id', 'idx_diag_patient');
        });
    }

    public function down(): void
    {
        Schema::table('diagnoses', function (Blueprint $table) {
            $table->dropIndex('idx_diag_patient');
            $table->dropColumn(['icd_code', 'is_primary', 'updated_at']);
        });
    }
};
