<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive only: first-time PATIENT Terms of Service & Privacy Notice acceptance.
 *
 * `terms_consent_pending` defaults to 0, so every existing account (all roles) is unaffected by this rollout.
 * It is switched on only when a brand-new patient account is created (email registration or first-time Google
 * sign-up) and switched off when the patient accepts. The remaining columns record that acceptance.
 *
 * Deliberately separate from `patient_consents` / `consent_documents`, which hold medical / document consents.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('terms_consent_pending')->default(false);
            $table->dateTime('terms_accepted_at')->nullable();
            $table->string('terms_version', 20)->nullable();
            $table->string('privacy_version', 20)->nullable();
            $table->string('consent_ip', 45)->nullable();            // IPv6-safe
            $table->string('consent_user_agent', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'terms_consent_pending', 'terms_accepted_at', 'terms_version',
                'privacy_version', 'consent_ip', 'consent_user_agent',
            ]);
        });
    }
};
