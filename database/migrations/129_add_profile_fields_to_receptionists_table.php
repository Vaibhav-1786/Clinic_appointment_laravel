<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additive: qualification and experience captured when a doctor adds a receptionist. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receptionists', function (Blueprint $table) {
            $table->string('qualification', 150)->nullable()->after('full_name');
            $table->unsignedTinyInteger('experience_years')->nullable()->after('qualification');
        });
    }

    public function down(): void
    {
        Schema::table('receptionists', function (Blueprint $table) {
            $table->dropColumn(['qualification', 'experience_years']);
        });
    }
};
