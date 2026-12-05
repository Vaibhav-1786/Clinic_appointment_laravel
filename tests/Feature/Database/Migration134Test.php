<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Migration 134 (Area as free text), exercised by calling its up()/down() directly.
 *
 * ISOLATION: this class does NOT use RefreshDatabase on purpose. MySQL DDL commits implicitly, so a transaction cannot
 * undo it. Instead setUp() refuses to run unless the connection's database name ends in "_test" (TestCase does the same,
 * and phpunit.xml.dist forces clinicconnect_test); tearDown() restores the "migrated" schema and deletes every row the
 * test created. Nothing here can touch the development database.
 *
 * Requires MySQL 8 (information_schema, UPDATE ... JOIN, BINARY comparison).
 */
class Migration134Test extends TestCase
{
    /** table => [text column => legacy id column] (same map as the migration) */
    private const MAP = [
        'patients' => ['area_name' => 'area_id'],
        'doctors' => ['area_name' => 'area_id'],
        'clinics' => ['area_name' => 'area_id'],
        'doctor_applications' => ['area_name' => 'area_id', 'clinic_area_name' => 'clinic_area_id'],
    ];

    private const CLEANUP = ['doctor_applications', 'doctors', 'patients', 'clinics', 'areas', 'cities', 'states', 'users'];

    private static ?object $migration = null;

    /** @var array<string,int> highest id per table before the test, so tearDown deletes only this test's rows */
    private array $maxIds = [];

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();   // refuses to continue unless the database name ends in _test

        $db = DB::getDatabaseName();
        if (! str_ends_with((string) $db, '_test') || $db === 'clinicconnect') {
            throw new RuntimeException("Migration134Test refuses to run against [{$db}]: only a database ending in _test is allowed.");
        }

        Artisan::call('migrate', ['--force' => true]);          // forward-only, on the _test database
        foreach (self::CLEANUP as $t) {
            $this->maxIds[$t] = (int) (DB::table($t)->max('id') ?? 0);
        }
        $this->assertTrue($this->allColumnsExist(), 'precondition: schema is in the migrated (134 applied) state');
    }

    protected function tearDown(): void
    {
        $db = DB::getDatabaseName();
        if (str_ends_with((string) $db, '_test') && $this->maxIds !== []) {
            $this->migration()->up();                            // idempotent: restores the migrated schema if a test rolled it back
            Schema::disableForeignKeyConstraints();
            try {
                foreach (self::CLEANUP as $t) {
                    DB::table($t)->where('id', '>', $this->maxIds[$t])->delete();
                }
            } finally {
                Schema::enableForeignKeyConstraints();
            }
        }
        parent::tearDown();
    }

    // ---------------------------------------------------------------------------------------------------------------
    // up()
    // ---------------------------------------------------------------------------------------------------------------

    public function test_up_backfills_all_five_text_columns_and_preserves_every_legacy_id(): void
    {
        $this->toLegacySchema();
        [$a1, $a2] = $this->twoAreas('Satellite', 'Bodakdev');

        $patient = $this->insertPatient(['area_id' => $a1]);
        $doctor = $this->insertDoctor(['area_id' => $a2]);
        $clinic = $this->insertClinic(['area_id' => $a1]);
        $app = $this->insertApplication(['area_id' => $a1, 'clinic_area_id' => $a2]);
        $noArea = $this->insertPatient(['area_id' => null]);
        $orphan = $this->insertDoctor(['area_id' => 987654]);            // doctors.area_id has no FK: an orphan id is possible

        $this->migration()->up();

        $this->assertSame('Satellite', DB::table('patients')->where('id', $patient)->value('area_name'));
        $this->assertSame('Bodakdev', DB::table('doctors')->where('id', $doctor)->value('area_name'));
        $this->assertSame('Satellite', DB::table('clinics')->where('id', $clinic)->value('area_name'));
        $row = DB::table('doctor_applications')->where('id', $app)->first();
        $this->assertSame('Satellite', $row->area_name);
        $this->assertSame('Bodakdev', $row->clinic_area_name);

        // legacy ids are untouched
        $this->assertSame($a1, (int) DB::table('patients')->where('id', $patient)->value('area_id'));
        $this->assertSame($a2, (int) DB::table('doctors')->where('id', $doctor)->value('area_id'));
        $this->assertSame($a1, (int) DB::table('clinics')->where('id', $clinic)->value('area_id'));
        $this->assertSame([$a1, $a2], [(int) $row->area_id, (int) $row->clinic_area_id]);

        // no id -> no text; an orphan id -> no text, id kept
        $this->assertNull(DB::table('patients')->where('id', $noArea)->value('area_name'));
        $this->assertNull(DB::table('patients')->where('id', $noArea)->value('area_id'));
        $this->assertNull(DB::table('doctors')->where('id', $orphan)->value('area_name'));
        $this->assertSame(987654, (int) DB::table('doctors')->where('id', $orphan)->value('area_id'));

        // the areas table itself is untouched
        $this->assertSame(['Bodakdev', 'Satellite'], DB::table('areas')->whereIn('id', [$a1, $a2])->orderBy('name')->pluck('name')->all());
    }

    public function test_up_is_rerunnable_and_never_overwrites_existing_text(): void
    {
        [$a1] = $this->twoAreas('Satellite', 'Bodakdev');
        $patient = $this->insertPatient(['area_id' => $a1, 'area_name' => 'Typed By User']);

        $this->migration()->up();     // schema already migrated: must be a no-op for data

        $this->assertSame('Typed By User', DB::table('patients')->where('id', $patient)->value('area_name'));
        $this->assertSame($a1, (int) DB::table('patients')->where('id', $patient)->value('area_id'));
        $this->assertTrue($this->allColumnsExist());
    }

    public function test_up_preserves_foreign_keys_and_indexes(): void
    {
        $this->toLegacySchema();
        $before = $this->constraintSnapshot();

        $this->migration()->up();
        $after = $this->constraintSnapshot();

        $this->assertEquals($before, $after, 'foreign keys and indexes are identical before and after up()');

        $fks = collect($after['fks'])->map(fn ($r) => "{$r->constraint_name}:{$r->table_name}.{$r->column_name}->{$r->referenced_table_name}.{$r->referenced_column_name}")->all();
        $this->assertContains('clinics_ibfk_3:clinics.area_id->areas.id', $fks);
        $this->assertContains('patients_ibfk_4:patients.area_id->areas.id', $fks);

        $idx = collect($after['indexes'])->map(fn ($r) => "{$r->table_name}.{$r->index_name}#{$r->seq_in_index}={$r->column_name}")->all();
        $this->assertContains('clinics.area_id#1=area_id', $idx);
        $this->assertContains('clinics.idx_clinic_location#1=state_id', $idx);
        $this->assertContains('clinics.idx_clinic_location#2=city_id', $idx);
        $this->assertContains('clinics.idx_clinic_location#3=area_id', $idx);
        $this->assertContains('patients.area_id#1=area_id', $idx);
    }

    public function test_clinics_area_id_becomes_nullable_and_keeps_its_type(): void
    {
        $this->toLegacySchema();
        $this->assertSame('NO', $this->clinicsAreaIdColumn()->is_nullable, 'legacy schema: NOT NULL');

        $this->migration()->up();

        $col = $this->clinicsAreaIdColumn();
        $this->assertSame('YES', $col->is_nullable);
        // MariaDB reports the legacy display width (`int(11)`), MySQL 8.0.19+ reports plain `int`; the TYPE (signed int) is what must be kept.
        $this->assertSame('int', preg_replace('/^int\(\d+\)/', 'int', strtolower($col->column_type)));

        // a clinic can now be created without any Area row
        $id = $this->insertClinic(['area_id' => null, 'area_name' => 'Free Text Area']);
        $this->assertNull(DB::table('clinics')->where('id', $id)->value('area_id'));
    }

    // ---------------------------------------------------------------------------------------------------------------
    // down(): refusals change NOTHING
    // ---------------------------------------------------------------------------------------------------------------

    public function test_rollback_is_refused_when_a_clinic_has_no_area_id(): void
    {
        $this->insertClinic(['area_id' => null, 'area_name' => 'Free Text Area']);

        $this->assertRollbackRefused('no area_id');
    }

    /** @return array<string,array{0:string,1:string,2:string,3:string}> */
    public static function mismatchedTextProvider(): array
    {
        $cases = [];
        foreach ([['patients', 'area_name', 'area_id'], ['doctors', 'area_name', 'area_id'], ['clinics', 'area_name', 'area_id'],
            ['doctor_applications', 'area_name', 'area_id'], ['doctor_applications', 'clinic_area_name', 'clinic_area_id']] as [$t, $c, $l]) {
            foreach (['capitalisation only (lower)' => 'satellite', 'capitalisation only (upper)' => 'SATELLITE', 'trailing space' => 'Satellite ', 'different text' => 'Somewhere Else'] as $label => $text) {
                $cases["{$t}.{$c}: {$label}"] = [$t, $c, $l, $text];
            }
        }

        return $cases;
    }

    #[DataProvider('mismatchedTextProvider')]
    public function test_rollback_is_refused_when_typed_text_differs_from_the_legacy_area_name(string $table, string $column, string $legacy, string $text): void
    {
        [$a1] = $this->twoAreas('Satellite', 'Bodakdev');
        $this->insertRow($table, [$legacy => $a1, $column => $text]);
        if ($table === 'clinics') {
            // keep the "no area_id" check out of the way: this test is about the text comparison only
            $this->assertSame(0, DB::table('clinics')->whereNull('area_id')->count());
        }

        $this->assertRollbackRefused("{$table}.{$column}");
    }

    public function test_rollback_is_refused_for_typed_text_that_has_no_legacy_area_at_all(): void
    {
        $this->insertPatient(['area_id' => null, 'area_name' => 'Typed With No Legacy Id']);

        $this->assertRollbackRefused('patients.area_name');
    }

    // ---------------------------------------------------------------------------------------------------------------
    // down(): success
    // ---------------------------------------------------------------------------------------------------------------

    public function test_rollback_succeeds_when_every_text_value_is_exactly_recoverable(): void
    {
        [$a1, $a2] = $this->twoAreas('Satellite', 'Bodakdev');
        $patient = $this->insertPatient(['area_id' => $a1, 'area_name' => 'Satellite']);
        $doctor = $this->insertDoctor(['area_id' => $a2, 'area_name' => 'Bodakdev']);
        $clinic = $this->insertClinic(['area_id' => $a1, 'area_name' => 'Satellite']);
        $app = $this->insertApplication(['area_id' => $a1, 'area_name' => 'Satellite', 'clinic_area_id' => $a2, 'clinic_area_name' => 'Bodakdev']);
        $blank = $this->insertPatient(['area_id' => null, 'area_name' => null]);   // nothing typed, nothing to lose

        $this->migration()->down();

        foreach (self::MAP as $table => $cols) {
            foreach (array_keys($cols) as $new) {
                $this->assertFalse(Schema::hasColumn($table, $new), "{$table}.{$new} dropped");
            }
        }
        $this->assertSame('NO', $this->clinicsAreaIdColumn()->is_nullable, 'clinics.area_id is NOT NULL again');

        // legacy ids and the areas table are intact
        $this->assertSame($a1, (int) DB::table('patients')->where('id', $patient)->value('area_id'));
        $this->assertSame($a2, (int) DB::table('doctors')->where('id', $doctor)->value('area_id'));
        $this->assertSame($a1, (int) DB::table('clinics')->where('id', $clinic)->value('area_id'));
        $row = DB::table('doctor_applications')->where('id', $app)->first();
        $this->assertSame([$a1, $a2], [(int) $row->area_id, (int) $row->clinic_area_id]);
        $this->assertNull(DB::table('patients')->where('id', $blank)->value('area_id'));
        $this->assertSame(2, DB::table('areas')->whereIn('id', [$a1, $a2])->count());

        // foreign keys survived the round trip
        $fks = collect($this->constraintSnapshot()['fks'])->pluck('constraint_name')->all();
        $this->assertContains('clinics_ibfk_3', $fks);
        $this->assertContains('patients_ibfk_4', $fks);
    }

    // ===============================================================================================================
    // helpers
    // ===============================================================================================================

    private int $loc = 0;

    private function migration(): object
    {
        return self::$migration ??= require database_path('migrations/134_convert_area_fields_to_text.php');
    }

    private function allColumnsExist(): bool
    {
        foreach (self::MAP as $table => $cols) {
            foreach (array_keys($cols) as $new) {
                if (! Schema::hasColumn($table, $new)) {
                    return false;
                }
            }
        }

        return true;
    }

    /** Roll 134 back (the test DB is empty of area data at this point) so the test can start from the legacy schema. */
    private function toLegacySchema(): void
    {
        $this->migration()->down();
        $this->assertFalse($this->allColumnsExist(), 'precondition: legacy schema');
    }

    private function assertRollbackRefused(string $messageFragment): void
    {
        $columnsBefore = $this->allColumnsExist();
        $nullableBefore = $this->clinicsAreaIdColumn()->is_nullable;

        try {
            $this->migration()->down();
            $this->fail('down() must refuse to run');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Rollback of 134 refused', $e->getMessage());
            $this->assertStringContainsString('NOTHING was changed', $e->getMessage());
            $this->assertStringContainsString($messageFragment, $e->getMessage());
        }

        // nothing changed: every column still exists, clinics.area_id is still nullable
        $this->assertTrue($columnsBefore && $this->allColumnsExist());
        $this->assertSame($nullableBefore, $this->clinicsAreaIdColumn()->is_nullable);
        $this->assertSame('YES', $this->clinicsAreaIdColumn()->is_nullable);
    }

    /** @return array{0:int,1:int} ids of two Areas in one fresh city */
    private function twoAreas(string $one, string $two): array
    {
        [, $city] = Fixtures::location();
        $this->loc = $city->id;

        return [
            (int) DB::table('areas')->insertGetId(['city_id' => $city->id, 'name' => $one]),
            (int) DB::table('areas')->insertGetId(['city_id' => $city->id, 'name' => $two]),
        ];
    }

    private function insertRow(string $table, array $attrs): int
    {
        return match ($table) {
            'patients' => $this->insertPatient($attrs),
            'doctors' => $this->insertDoctor($attrs),
            'clinics' => $this->insertClinic($attrs),
            'doctor_applications' => $this->insertApplication($attrs),
        };
    }

    private function insertPatient(array $attrs): int
    {
        $n = ++$this->seq.'-'.Fixtures::next();

        return (int) DB::table('patients')->insertGetId($attrs + ['user_id' => Fixtures::user('patient')->id, 'patient_code' => 'PM'.$n, 'full_name' => 'Migration Patient']);
    }

    private function insertDoctor(array $attrs): int
    {
        $n = ++$this->seq.'-'.Fixtures::next();

        return (int) DB::table('doctors')->insertGetId($attrs + ['user_id' => Fixtures::user('doctor')->id, 'doctor_code' => 'DM'.$n, 'full_name' => 'Migration Doctor']);
    }

    private function insertClinic(array $attrs): int
    {
        [$state, $city] = Fixtures::location();
        $n = ++$this->seq.'-'.Fixtures::next();
        // legacy schema needs a valid area_id; callers pass area_id explicitly (null only on the migrated schema)
        if (! array_key_exists('area_id', $attrs)) {
            $attrs['area_id'] = (int) DB::table('areas')->insertGetId(['city_id' => $city->id, 'name' => 'Fallback '.$n]);
        }

        return (int) DB::table('clinics')->insertGetId($attrs + ['name' => 'Migration Clinic '.$n, 'clinic_code' => 'CM'.$n, 'state_id' => $state->id, 'city_id' => $city->id]);
    }

    private function insertApplication(array $attrs): int
    {
        return (int) DB::table('doctor_applications')->insertGetId($attrs + ['full_name' => 'Migration Applicant '.++$this->seq]);
    }

    private function clinicsAreaIdColumn(): object
    {
        return DB::selectOne(
            'SELECT IS_NULLABLE AS is_nullable, COLUMN_TYPE AS column_type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [DB::getDatabaseName(), 'clinics', 'area_id'],
        );
    }

    /** @return array{fks: array<int,object>, indexes: array<int,object>} for the four tables this migration touches */
    private function constraintSnapshot(): array
    {
        $db = DB::getDatabaseName();
        $in = "'patients','doctors','clinics','doctor_applications'";

        return [
            'fks' => DB::select("SELECT k.CONSTRAINT_NAME AS constraint_name, k.TABLE_NAME AS table_name, k.COLUMN_NAME AS column_name,
                    k.REFERENCED_TABLE_NAME AS referenced_table_name, k.REFERENCED_COLUMN_NAME AS referenced_column_name, r.DELETE_RULE AS delete_rule, r.UPDATE_RULE AS update_rule
                FROM information_schema.KEY_COLUMN_USAGE k
                JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
                WHERE k.TABLE_SCHEMA = ? AND k.TABLE_NAME IN ({$in}) AND k.REFERENCED_TABLE_NAME IS NOT NULL
                ORDER BY k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION", [$db]),
            'indexes' => DB::select("SELECT TABLE_NAME AS table_name, INDEX_NAME AS index_name, SEQ_IN_INDEX AS seq_in_index, COLUMN_NAME AS column_name, NON_UNIQUE AS non_unique
                FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ({$in})
                ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX", [$db]),
        ];
    }
}
