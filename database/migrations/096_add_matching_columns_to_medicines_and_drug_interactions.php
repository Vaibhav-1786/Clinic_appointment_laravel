<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Milestone 6 (additive): generic_name lets interaction matching work on active ingredient; `source` labels where an interaction row came from. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medicines', function (Blueprint $table) {
            $table->string('generic_name', 150)->nullable()->after('name');
            $table->index('name', 'idx_medicines_name');
            $table->index('generic_name', 'idx_medicines_generic');
        });
        Schema::table('drug_interactions', function (Blueprint $table) {
            $table->string('source', 60)->default('legacy')->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('drug_interactions', function (Blueprint $table) {
            $table->dropColumn('source');
        });
        Schema::table('medicines', function (Blueprint $table) {
            $table->dropIndex('idx_medicines_name');
            $table->dropIndex('idx_medicines_generic');
            $table->dropColumn('generic_name');
        });
    }
};
