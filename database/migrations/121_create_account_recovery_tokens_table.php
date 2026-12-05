<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 11 (additive). Single-use, expiring tokens for Doctor ID / Receptionist ID / Clinic ID recovery.
 * Only a SHA-256 hash of the token is stored. Deliberately separate from password_reset_tokens.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_recovery_tokens', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('user_id');
            $table->string('purpose', 20);                 // doctor_id | receptionist_id | clinic_id
            $table->char('token_hash', 64);
            $table->dateTime('expires_at');
            $table->dateTime('consumed_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->unique('token_hash', 'uq_recovery_token_hash');
            $table->index(['user_id', 'purpose'], 'idx_recovery_user_purpose');
            $table->index('expires_at', 'idx_recovery_expires');
            $table->foreign('user_id', 'fk_recovery_user')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_recovery_tokens');
    }
};
