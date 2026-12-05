<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Milestone 6: append-only corrections/additions to a SIGNED consultation note. Rows are never updated or deleted by the application. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_note_addenda', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('consultation_note_id');
            $table->integer('doctor_id');
            $table->text('body');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('consultation_note_id', 'idx_cna_note');
            $table->foreign('consultation_note_id', 'fk_cna_note')->references('id')->on('consultation_notes')->cascadeOnDelete();
            $table->foreign('doctor_id', 'fk_cna_doctor')->references('id')->on('doctors');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_note_addenda');
    }
};
