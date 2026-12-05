<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Generated from the original ClinicConnect MySQL schema (schema.sql + migrations 001-018).
 * Column names, types, defaults, named indexes and foreign keys are preserved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application_timeline_events', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('application_id');
            $table->enum('step_key', ['SUBMITTED', 'DOCUMENTS_UPLOADED', 'ADMIN_REVIEW', 'DOCUMENTS_VERIFIED', 'ORGANIZATION_ASSIGNED', 'APPROVED', 'REJECTED', 'DOCTOR_ACTIVE']);
            $table->enum('status', ['PENDING', 'IN_PROGRESS', 'DONE', 'SKIPPED'])->default('DONE');
            $table->integer('performed_by_admin_id')->nullable();
            $table->string('comment', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index(['application_id', 'created_at'], 'idx_timeline_application');
            $table->index('performed_by_admin_id', 'performed_by_admin_id');
            $table->foreign('application_id', 'application_timeline_events_ibfk_1')->references('id')->on('doctor_applications')->cascadeOnDelete();
            $table->foreign('performed_by_admin_id', 'application_timeline_events_ibfk_2')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_timeline_events');
    }
};
