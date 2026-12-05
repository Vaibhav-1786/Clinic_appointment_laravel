<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 8 (additive). Every stored no-show risk assessment keeps its score, level, the exact factors that produced it and the
 * rule-set version, so a score can always be explained and audited later. A planning aid only - never used to deny or cancel anything.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('no_show_risk_snapshots', function (Blueprint $t) {
            $t->integer('id', true);
            $t->integer('appointment_id');
            $t->integer('patient_id');
            $t->integer('clinic_id');
            $t->unsignedSmallInteger('score');
            $t->enum('level', ['LOW', 'MEDIUM', 'HIGH']);
            $t->json('factors');
            $t->string('rules_version', 20);
            $t->timestamp('computed_at')->useCurrent();
            $t->integer('reviewed_by_user_id')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_note', 255)->nullable();
            $t->index(['appointment_id', 'id'], 'idx_risk_appointment');
            $t->index(['clinic_id', 'level'], 'idx_risk_clinic_level');
            $t->foreign('appointment_id', 'fk_risk_appointment')->references('id')->on('appointments')->cascadeOnDelete();
            $t->foreign('patient_id', 'fk_risk_patient')->references('id')->on('patients')->cascadeOnDelete();
            $t->foreign('clinic_id', 'fk_risk_clinic')->references('id')->on('clinics')->cascadeOnDelete();
            $t->foreign('reviewed_by_user_id', 'fk_risk_reviewer')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('no_show_risk_snapshots');
    }
};
