<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NEW (not in the original): explicit recurring breaks (e.g. lunch) inside a working window.
 * The original expressed a break only as a gap between two availability windows; that still works.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctor_breaks', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('doctor_id');
            $table->integer('clinic_id');
            $table->tinyInteger('day_of_week');          // 0 = Monday (same convention as doctor_availability)
            $table->time('start_time');
            $table->time('end_time');
            $table->string('label', 100)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index(['doctor_id', 'clinic_id', 'day_of_week'], 'idx_breaks_doctor_clinic_day');
            $table->foreign('doctor_id', 'fk_breaks_doctor')->references('id')->on('doctors')->cascadeOnDelete();
            $table->foreign('clinic_id', 'fk_breaks_clinic')->references('id')->on('clinics')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_breaks');
    }
};
