<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 7 (additive): insurance profile extras. policy_number and member_id are WIDENED (100 -> 500) so new values can be
 * stored encrypted at rest; legacy plaintext rows keep working (the model cast reads both) and can be encrypted with
 * `php artisan billing:encrypt-insurance`. Rollback narrows the columns back only if no value is longer than 100 characters.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE insurance_profiles MODIFY policy_number VARCHAR(500) NOT NULL, MODIFY member_id VARCHAR(500) NULL');
        Schema::table('insurance_profiles', function (Blueprint $t) {
            $t->integer('family_member_id')->nullable()->after('patient_id');
            $t->string('policy_holder_name', 150)->nullable()->after('member_id');
            $t->decimal('sum_insured', 12, 2)->nullable()->after('policy_type');
            $t->decimal('coverage_percent', 5, 2)->nullable()->after('sum_insured');
            $t->index(['patient_id', 'is_active'], 'idx_insurance_patient_active');
            $t->foreign('family_member_id', 'insurance_family_fk')->references('id')->on('family_members')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('insurance_profiles')->whereRaw('CHAR_LENGTH(policy_number) > 100 OR CHAR_LENGTH(COALESCE(member_id, "")) > 100')->exists()) {
            throw new RuntimeException('Cannot roll back: encrypted insurance values exceed 100 characters. Decrypt them first (no command is provided; restore from backup).');
        }
        Schema::table('insurance_profiles', function (Blueprint $t) {
            $t->dropForeign('insurance_family_fk');
            $t->dropIndex('idx_insurance_patient_active');
            $t->dropColumn(['family_member_id', 'policy_holder_name', 'sum_insured', 'coverage_percent']);
        });
        DB::statement('ALTER TABLE insurance_profiles MODIFY policy_number VARCHAR(100) NOT NULL, MODIFY member_id VARCHAR(100) NULL');
    }
};
