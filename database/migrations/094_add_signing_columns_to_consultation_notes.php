<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Milestone 6 (additive): notes can be signed (then immutable; corrections are addenda). Legacy notes stay 'draft' (editable, as before). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultation_notes', function (Blueprint $table) {
            $table->enum('status', ['draft', 'signed'])->default('draft')->after('source');
            $table->timestamp('signed_at')->nullable()->after('status');
            $table->char('content_hash', 64)->nullable()->after('signed_at');
        });
    }

    public function down(): void
    {
        Schema::table('consultation_notes', function (Blueprint $table) {
            $table->dropColumn(['status', 'signed_at', 'content_hash']);
        });
    }
};
