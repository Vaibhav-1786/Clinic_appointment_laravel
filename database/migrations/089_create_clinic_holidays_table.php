<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** NEW (not in the original): clinic-wide closed days. Doctor leave stays in the original doctor_leaves table. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinic_holidays', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('clinic_id');
            $table->date('holiday_date');
            $table->string('reason', 255)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->unique(['clinic_id', 'holiday_date'], 'uq_clinic_holiday');
            $table->foreign('clinic_id', 'fk_clinic_holidays_clinic')->references('id')->on('clinics')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_holidays');
    }
};
