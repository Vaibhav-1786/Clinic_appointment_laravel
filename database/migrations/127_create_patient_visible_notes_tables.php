<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M6 completion — patient-visible consultation notes (additive). Deliberately NOT a column on consultation_notes:
 * the internal note and the patient-facing text are different rows, so no query on one can leak the other.
 * `title/body` are the doctor's working copy; `published_*` is the ONLY text a patient can ever read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_visible_notes', function (Blueprint $table) {
            $table->id();
            $table->integer('appointment_id');
            $table->integer('doctor_id');
            $table->integer('patient_id');
            $table->integer('family_member_id')->nullable();
            $table->integer('clinic_id');
            $table->string('title', 150);
            $table->text('body');
            $table->string('status', 10)->default('draft');              // draft | published | withdrawn
            $table->unsignedInteger('published_version')->default(0);
            $table->string('published_title', 150)->nullable();
            $table->text('published_body')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->integer('published_by_user_id')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('withdrawn_reason', 250)->nullable();
            $table->timestamps();
            $table->unique(['appointment_id', 'doctor_id'], 'uq_pvn_appt_doctor');
            $table->index(['patient_id', 'status'], 'idx_pvn_patient_status');
            $table->foreign('appointment_id', 'fk_pvn_appt')->references('id')->on('appointments')->restrictOnDelete();
            $table->foreign('doctor_id', 'fk_pvn_doctor')->references('id')->on('doctors')->restrictOnDelete();
            $table->foreign('patient_id', 'fk_pvn_patient')->references('id')->on('patients')->restrictOnDelete();
            $table->foreign('family_member_id', 'fk_pvn_family')->references('id')->on('family_members')->restrictOnDelete();
        });

        Schema::create('patient_visible_note_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('note_id');
            $table->string('event', 20);                                 // created | edited | published | republished | withdrawn | viewed
            $table->unsignedInteger('version')->default(0);
            $table->integer('actor_user_id')->nullable();
            $table->string('actor_role', 20)->nullable();
            $table->string('content_hash', 64)->nullable();              // SHA-256 of the published text at that moment (no text stored here)
            $table->string('detail', 250)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->foreign('note_id', 'fk_pvne_note')->references('id')->on('patient_visible_notes')->restrictOnDelete();
            $table->index(['note_id', 'id'], 'idx_pvne_note');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_visible_note_events');
        Schema::dropIfExists('patient_visible_notes');
    }
};
