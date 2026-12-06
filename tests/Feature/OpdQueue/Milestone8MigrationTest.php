<?php

namespace Tests\Feature\OpdQueue;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Migration rehearsal on the disposable test database: roll the 6 Milestone 8 migrations back, write legacy-style opd_queue / notifications
 * rows as the old application could have, migrate forward and verify identity, backfills and the guards. Group: migration.
 * Runs migrate:fresh afterwards, so it only runs against a database whose name ends in "_test".
 */
#[\PHPUnit\Framework\Attributes\Group('migration')]
class Milestone8MigrationTest extends TestCase
{
    private const STEPS = 31;   // 31 = the patient terms consent migration (135) + the 2 onboarding migrations (132, 133) + the 1 clinic-workflow migration + the 5 M6-completion migrations + the 3 Milestone 11 + the 7 Milestone 10 + the 3 Milestone 9 migrations (rolled back first, appended after M8) + the 6 Milestone 8 migrations under test

    private const NEW_TABLES = ['opd_token_counters', 'opd_queue_history', 'notification_user_settings', 'appointment_reminders', 'notification_deliveries', 'notification_delivery_attempts', 'no_show_risk_snapshots'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', (string) config('database.connections.mysql.database'));
        Artisan::call('migrate:fresh');
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh');
        parent::tearDown();
    }

    private function legacyWorld(): array
    {
        $c = Fixtures::clinic();
        $d = Fixtures::doctor($c);
        $p = Fixtures::patient();
        $a1 = Fixtures::appointment($p, $d, $c, '2030-03-01', '09:00:00', 'CHECKED_IN');
        $a2 = Fixtures::appointment(Fixtures::patient(), $d, $c, '2030-03-01', '09:15:00', 'COMPLETED');

        return compact('c', 'd', 'p', 'a1', 'a2');
    }

    private function q(array $w, array $o): int
    {
        return DB::table('opd_queue')->insertGetId($o + ['clinic_id' => $w['c']->id, 'doctor_id' => $w['d']->id, 'visit_type' => 'APPOINTMENT', 'status' => 'Waiting', 'priority' => 'normal', 'check_in_time' => '2030-03-01 04:00:00']);
    }

    public function test_rollback_removes_only_milestone_8_objects_and_forward_migration_restores_them(): void
    {
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => self::STEPS, '--force' => true]));
        foreach (self::NEW_TABLES as $t) {
            $this->assertFalse(Schema::hasTable($t), "$t must be gone after rollback");
        }
        foreach (['opd_queue', 'notifications', 'appointments', 'invoices', 'medicine_reminder_logs', 'reminder_escalation_tasks'] as $t) {
            $this->assertTrue(Schema::hasTable($t), "$t belongs to earlier milestones and must survive");
        }
        $this->assertFalse(Schema::hasColumn('opd_queue', 'queue_date'));
        $this->assertFalse(Schema::hasColumn('notifications', 'clinic_id'));
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        foreach (self::NEW_TABLES as $t) {
            $this->assertTrue(Schema::hasTable($t), "$t is back");
        }
        $this->assertTrue(Schema::hasColumn('opd_queue', 'active_key'));
    }

    public function test_legacy_queue_and_notification_rows_survive_with_ids_and_get_sensible_backfills(): void
    {
        Artisan::call('migrate:rollback', ['--step' => self::STEPS, '--force' => true]);
        $w = $this->legacyWorld();
        $first = $this->q($w, ['appointment_id' => $w['a1']->id, 'patient_id' => $w['p']->id, 'token_number' => 1]);
        $dupActive = $this->q($w, ['appointment_id' => $w['a1']->id, 'patient_id' => $w['p']->id, 'token_number' => 2]);
        $done = $this->q($w, ['appointment_id' => $w['a2']->id, 'patient_id' => $w['a2']->patient_id, 'token_number' => 3, 'status' => 'Completed']);
        $walk = $this->q($w, ['patient_id' => null, 'walk_in_name' => 'Legacy Walk-in', 'visit_type' => 'WALK-IN', 'token_number' => 4, 'priority' => 'urgent']);
        $nid = DB::table('notifications')->insertGetId(['user_id' => $w['p']->user_id, 'type' => 'legacy', 'category' => 'system', 'title' => 'Old note', 'message' => 'Kept']);
        $before = DB::table('opd_queue')->orderBy('id')->get(['id', 'appointment_id', 'patient_id', 'walk_in_name', 'token_number', 'status', 'priority', 'visit_type'])->map(fn ($r) => (array) $r)->all();

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $this->assertEquals($before, DB::table('opd_queue')->orderBy('id')->get(['id', 'appointment_id', 'patient_id', 'walk_in_name', 'token_number', 'status', 'priority', 'visit_type'])->map(fn ($r) => (array) $r)->all());
        foreach ([$first, $dupActive, $done, $walk] as $id) {
            $this->assertNotNull(DB::table('opd_queue')->find($id)->queue_date, 'queue_date backfilled');
        }
        $this->assertSame('2030-03-01', substr((string) DB::table('opd_queue')->find($first)->queue_date, 0, 10));
        $this->assertNotNull(DB::table('opd_queue')->find($first)->active_key, 'the lowest-id active entry keeps the active key');
        $this->assertNull(DB::table('opd_queue')->find($dupActive)->active_key, 'a legacy duplicate active entry is left inactive-keyed, not deleted');
        $this->assertNull(DB::table('opd_queue')->find($done)->active_key);
        $this->assertSame('Old note', DB::table('notifications')->find($nid)->title);
        $this->assertSame('normal', DB::table('notifications')->find($nid)->priority);
    }

    public function test_legacy_duplicate_token_numbers_stop_the_migration_with_a_clear_message_and_change_nothing(): void
    {
        Artisan::call('migrate:rollback', ['--step' => self::STEPS, '--force' => true]);
        $w = $this->legacyWorld();
        $this->q($w, ['patient_id' => $w['p']->id, 'token_number' => 7, 'visit_type' => 'WALK-IN', 'walk_in_name' => 'A']);
        $this->q($w, ['patient_id' => null, 'token_number' => 7, 'visit_type' => 'WALK-IN', 'walk_in_name' => 'B']);
        try {
            Artisan::call('migrate', ['--force' => true]);
            $this->fail('expected the duplicate guard to stop the migration');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('token', strtolower($e->getMessage()));
        }
        $this->assertSame(2, DB::table('opd_queue')->count(), 'no legacy row was touched or removed');
        $this->assertFalse(Schema::hasColumn('opd_queue', 'queue_date'));
    }

    public function test_rollback_does_not_destroy_rows_that_use_the_new_priority_values(): void
    {
        $w = $this->legacyWorld();
        $id = $this->q($w, ['patient_id' => $w['p']->id, 'token_number' => 1, 'visit_type' => 'WALK-IN', 'walk_in_name' => 'X', 'queue_date' => '2030-03-01', 'priority' => 'follow_up']);
        Artisan::call('migrate:rollback', ['--step' => self::STEPS, '--force' => true]);
        $this->assertNotNull(DB::table('opd_queue')->find($id), 'the row survives the rollback');
        Artisan::call('migrate', ['--force' => true]);
        $this->assertSame('follow_up', DB::table('opd_queue')->find($id)->priority);
    }

    public function test_the_two_legacy_reminder_tables_are_untouched_by_milestone_8(): void
    {
        // Milestone 10 deliberately ADDS three nullable columns to medicine_reminder_logs and rolls them back with the steps below;
        // this test is about Milestone 8 not altering the legacy tables, so those three M10 columns are ignored here.
        $m10 = ['schedule_id', 'scheduled_at', 'notified_at'];
        $cols = fn (string $t) => array_values(array_diff(Schema::getColumnListing($t), $m10));
        $before = [$cols('medicine_reminder_logs'), $cols('reminder_escalation_tasks')];
        Artisan::call('migrate:rollback', ['--step' => self::STEPS, '--force' => true]);
        $this->assertSame($before, [$cols('medicine_reminder_logs'), $cols('reminder_escalation_tasks')]);
        Artisan::call('migrate', ['--force' => true]);
        $this->assertSame($before, [$cols('medicine_reminder_logs'), $cols('reminder_escalation_tasks')]);
    }

    public function test_new_foreign_keys_and_unique_indexes_exist(): void
    {
        $idx = fn (string $t) => collect(DB::select("SHOW INDEX FROM `$t`"))->pluck('Key_name')->unique()->all();
        $this->assertContains('uq_opd_token', $idx('opd_queue'));
        $this->assertContains('uq_opd_active', $idx('opd_queue'));
        $this->assertContains('uq_reminder_appt_kind', $idx('appointment_reminders'));
        $this->assertContains('uq_delivery_subject', $idx('notification_deliveries'));
        $fks = DB::select("SELECT TABLE_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME IN ('appointment_reminders','no_show_risk_snapshots')");
        $this->assertGreaterThanOrEqual(2, count($fks));
    }
}
