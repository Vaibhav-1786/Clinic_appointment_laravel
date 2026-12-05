<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Area becomes free text. Strictly additive:
 *
 *  - adds nullable VARCHAR(150) text columns next to the legacy id columns (named *_area_name, never `area`,
 *    which would collide with the existing Eloquent area() relationships);
 *  - backfills them from areas.name wherever a valid legacy id exists (only into still-empty columns);
 *  - makes clinics.area_id nullable (type, foreign key clinics_ibfk_3 and its indexes are untouched), so a clinic
 *    can be created without an `areas` row.
 *
 * Never touched: the `areas` table, every legacy *area_id value, every foreign key, every other column.
 *
 * down() refuses, BEFORE changing anything, when it would lose information:
 *   1. a clinic has no area_id (NOT NULL could not be restored, and Area rows are never invented), or
 *   2. any new text value is not EXACTLY recoverable from its legacy Area row (user-typed text). "Exactly" means a
 *      byte-for-byte BINARY comparison: capitalisation, accents and trailing spaces all count as differences, so the
 *      column's case-insensitive collation can never hide a difference.
 * MySQL DDL is not transactional, so both methods are re-runnable (hasColumn guards).
 */
return new class extends Migration
{
    /** table => [new text column => legacy id column it is backfilled from / recoverable from] */
    private const MAP = [
        'patients' => ['area_name' => 'area_id'],
        'doctors' => ['area_name' => 'area_id'],
        'clinics' => ['area_name' => 'area_id'],
        'doctor_applications' => ['area_name' => 'area_id', 'clinic_area_name' => 'clinic_area_id'],
    ];

    public function up(): void
    {
        foreach (self::MAP as $table => $cols) {
            foreach ($cols as $new => $legacy) {
                if (! Schema::hasColumn($table, $new)) {
                    Schema::table($table, fn (Blueprint $t) => $t->string($new, 150)->nullable()->after($legacy));
                }
            }
        }

        // Backfill: only rows whose legacy id points at a real Area, and only where the text is still empty.
        foreach (self::MAP as $table => $cols) {
            foreach ($cols as $new => $legacy) {
                DB::update("UPDATE `{$table}` t JOIN `areas` a ON a.`id` = t.`{$legacy}` SET t.`{$new}` = a.`name` WHERE t.`{$new}` IS NULL");
            }
        }

        // NOT NULL -> NULL only; the column type stays INT so the foreign key and indexes are preserved as they are.
        DB::statement('ALTER TABLE `clinics` MODIFY `area_id` INT NULL');
    }

    public function down(): void
    {
        // ---- Safety checks: read-only, run before any change ----------------------------------------------
        $problems = [];

        $noId = DB::table('clinics')->whereNull('area_id')->count();
        if ($noId > 0) {
            $problems[] = "{$noId} clinic(s) have no area_id, so clinics.area_id cannot be restored to NOT NULL";
        }

        foreach (self::MAP as $table => $cols) {
            foreach ($cols as $new => $legacy) {
                if (! Schema::hasColumn($table, $new)) {
                    continue;
                }
                // Text that is NOT exactly (binary-equal) the name of the Area its legacy id points to cannot be
                // recovered after the drop. BINARY makes the comparison collation-independent and case-sensitive.
                $lost = DB::table("{$table} as t")
                    ->whereNotNull("t.{$new}")->whereRaw("BINARY t.`{$new}` <> ''")
                    ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('areas as a')
                        ->whereColumn('a.id', "t.{$legacy}")->whereRaw("BINARY a.`name` = BINARY t.`{$new}`"))
                    ->count();
                if ($lost > 0) {
                    $problems[] = "{$table}.{$new}: {$lost} value(s) are not exactly (case-sensitive) recoverable from the legacy Area relation";
                }
            }
        }

        if ($problems !== []) {
            throw new RuntimeException("Rollback of 134 refused; NOTHING was changed. Export or keep this data first:\n - ".implode("\n - ", $problems));
        }

        // ---- Safe: every text value is reproducible from the legacy Area row ------------------------------
        DB::statement('ALTER TABLE `clinics` MODIFY `area_id` INT NOT NULL');

        foreach (self::MAP as $table => $cols) {
            foreach (array_keys($cols) as $new) {
                if (Schema::hasColumn($table, $new)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropColumn($new));
                }
            }
        }
    }
};
