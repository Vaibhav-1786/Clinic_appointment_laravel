<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Milestone 10 consent vault. Events are append-only (model guard + DB triggers). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_consents', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('patient_id');
            $table->string('purpose', 40);
            $table->string('data_categories', 255);       // csv of: appointment,diagnosis,prescription,vital,document
            $table->string('recipient_type', 20);         // doctor | clinic
            $table->integer('recipient_doctor_id')->nullable();
            $table->integer('recipient_clinic_id')->nullable();
            $table->integer('second_opinion_request_id')->nullable();
            $table->enum('status', ['ACTIVE', 'WITHDRAWN'])->default('ACTIVE');
            $table->dateTime('effective_at');
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('withdrawn_at')->nullable();
            $table->string('withdrawn_reason', 255)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->index(['patient_id', 'status'], 'idx_consent_patient_status');
            $table->index(['recipient_doctor_id', 'status'], 'idx_consent_recipient');
            $table->foreign('patient_id', 'fk_pconsent_patient')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('recipient_doctor_id', 'fk_pconsent_doctor')->references('id')->on('doctors')->nullOnDelete();
            $table->foreign('recipient_clinic_id', 'fk_pconsent_clinic')->references('id')->on('clinics')->nullOnDelete();
        });

        Schema::create('patient_consent_events', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('consent_id');
            $table->integer('patient_id');
            $table->string('event', 20);                  // GRANTED | WITHDRAWN | EXPIRED | ACCESSED | DENIED
            $table->integer('actor_user_id')->nullable();
            $table->string('actor_role', 20)->nullable();
            $table->string('detail', 255)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index(['consent_id', 'id'], 'idx_consent_events');
            $table->foreign('consent_id', 'fk_pcevent_consent')->references('id')->on('patient_consents')->cascadeOnDelete();
        });

        DB::unprepared("CREATE TRIGGER trg_consent_events_no_update BEFORE UPDATE ON patient_consent_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'patient_consent_events is append-only'");
        DB::unprepared("CREATE TRIGGER trg_consent_events_no_delete BEFORE DELETE ON patient_consent_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'patient_consent_events is append-only'");
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_consent_events_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_consent_events_no_delete');
        Schema::dropIfExists('patient_consent_events');
        Schema::dropIfExists('patient_consents');
    }
};
