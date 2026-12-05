<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M6 completion — medicine catalogue management (additive). Existing columns and rows are untouched;
 * prescription_items keep their own copy of the medicine name, so editing the catalogue never rewrites a prescription.
 * dedupe_key = lower(name|strength|dosage_form); pre-existing duplicates get a '#id' suffix so the unique index can be added safely.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medicines', function (Blueprint $table) {
            $table->string('strength', 60)->nullable()->after('generic_name');
            $table->string('dosage_form', 60)->nullable()->after('strength');
            $table->boolean('is_active')->default(true)->after('allergen_tags');
            $table->timestamp('deactivated_at')->nullable()->after('is_active');
            $table->timestamp('updated_at')->nullable()->after('created_at');
            $table->string('dedupe_key', 300)->nullable()->after('batch_number');
        });

        $seen = [];
        DB::table('medicines')->orderBy('id')->select('id', 'name')->get()->each(function ($m) use (&$seen) {
            $key = mb_strtolower(trim($m->name)).'||';
            if (isset($seen[$key])) {
                $key .= '#'.$m->id;
            }
            $seen[$key] = true;
            DB::table('medicines')->where('id', $m->id)->update(['dedupe_key' => mb_substr($key, 0, 300)]);
        });

        Schema::table('medicines', function (Blueprint $table) {
            $table->unique('dedupe_key', 'uq_medicines_dedupe');
            $table->index(['is_active', 'name'], 'idx_medicines_active_name');
        });
    }

    public function down(): void
    {
        Schema::table('medicines', function (Blueprint $table) {
            $table->dropUnique('uq_medicines_dedupe');
            $table->dropIndex('idx_medicines_active_name');
            $table->dropColumn(['strength', 'dosage_form', 'is_active', 'deactivated_at', 'updated_at', 'dedupe_key']);
        });
    }
};
