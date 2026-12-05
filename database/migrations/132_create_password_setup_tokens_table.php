<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hashed one-time tokens for the "set your password" onboarding e-mail (doctor approval / receptionist welcome).
 * Same shape as Laravel's password_reset_tokens; kept separate so its longer lifetime (auth.passwords.onboarding.expire)
 * cannot extend an ordinary forgot-password link. Additive: no existing table is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('password_setup_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_setup_tokens');
    }
};
