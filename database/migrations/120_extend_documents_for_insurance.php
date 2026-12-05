<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Milestone 10: insurance documents reuse the existing versioned `documents` table and the existing insurance_profiles records. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $t) {
            $t->integer('insurance_profile_id')->nullable();
            $t->date('expires_on')->nullable();
            $t->string('mime_type', 100)->nullable();
            $t->integer('size_bytes')->nullable();
            $t->index('insurance_profile_id', 'idx_documents_insurance');
            $t->foreign('insurance_profile_id', 'fk_documents_insurance')->references('id')->on('insurance_profiles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $t) {
            $t->dropForeign('fk_documents_insurance');
            $t->dropIndex('idx_documents_insurance');
            $t->dropColumn(['insurance_profile_id', 'expires_on', 'mime_type', 'size_bytes']);
        });
    }
};
