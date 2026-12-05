<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M6 completion — cross-clinic history (additive): clinic participation flag + append-only access log (granted AND denied attempts). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinics', function (Blueprint $table) {
            $table->boolean('cross_clinic_sharing')->default(true);      // clinic-level opt-out; consent is still required per patient
        });

        Schema::create('cross_clinic_access_logs', function (Blueprint $table) {
            $table->id();
            $table->integer('viewer_user_id');
            $table->integer('viewer_doctor_id')->nullable();
            $table->integer('viewer_clinic_id')->nullable();
            $table->integer('patient_id');
            $table->integer('consent_id')->nullable();
            $table->integer('source_clinic_id')->nullable();
            $table->string('category', 20);
            $table->string('outcome', 10);                               // granted | denied
            $table->string('reason', 60)->nullable();                    // e.g. consent_withdrawn, consent_expired, clinic_not_participating
            $table->unsignedInteger('record_count')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['patient_id', 'created_at'], 'idx_ccal_patient');
            $table->index(['viewer_user_id', 'created_at'], 'idx_ccal_viewer');
            $table->foreign('patient_id', 'fk_ccal_patient')->references('id')->on('patients')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cross_clinic_access_logs');
        Schema::table('clinics', fn (Blueprint $t) => $t->dropColumn('cross_clinic_sharing'));
    }
};
