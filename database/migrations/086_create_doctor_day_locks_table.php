<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stable per-doctor/per-day guard rows. A booking transaction does
 *   INSERT IGNORE ... ; SELECT ... FOR UPDATE
 * on (doctor_id, lock_date) FIRST, which serialises every booking/reschedule for that doctor and
 * day (MySQL/InnoDB row lock on a row that always exists, so there are no gap-lock surprises).
 * Rows hold no data and may be pruned for past dates (php artisan appointments:prune-locks).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctor_day_locks', function (Blueprint $table) {
            $table->integer('doctor_id');
            $table->date('lock_date');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->primary(['doctor_id', 'lock_date']);
            $table->foreign('doctor_id', 'fk_doctor_day_locks_doctor')->references('id')->on('doctors')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_day_locks');
    }
};
