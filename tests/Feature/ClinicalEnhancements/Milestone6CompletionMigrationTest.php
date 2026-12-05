<?php

namespace Tests\Feature\ClinicalEnhancements;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * The five M6-completion migrations are additive and reversible, legacy rows survive them with ids intact, family attribution is back-filled
 * from each record's own appointment, and legacy duplicate medicines do not block the new unique key. Manages its own schema.
 */
class Milestone6CompletionMigrationTest extends TestCase
{
    private const NEW = [
        'medicines' => ['strength', 'dosage_form', 'is_active', 'deactivated_at', 'updated_at', 'dedupe_key'],
        'care_checklist_items' => ['status', 'clinic_id', 'created_by_user_id', 'status_changed_by_user_id', 'status_changed_at', 'skipped_reason', 'updated_at', 'family_member_id'],
        'clinics' => ['cross_clinic_sharing'],
        'vitals' => ['family_member_id'], 'diagnoses' => ['family_member_id'], 'prescriptions' => ['family_member_id'], 'consultation_notes' => ['family_member_id'],
    ];
    private const NEW_TABLES = ['care_checklist_events', 'cross_clinic_access_logs', 'patient_visible_notes', 'patient_visible_note_events'];

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        parent::tearDown();
    }

    public function test_rollback_removes_only_the_new_objects_and_forward_migration_restores_them_with_legacy_rows_intact(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => 11, '--force' => true]));
        foreach (self::NEW as $t => $cols) {
            foreach ($cols as $c) {
                $this->assertFalse(Schema::hasColumn($t, $c), "$t.$c should be gone after rollback");
            }
        }
        foreach (self::NEW_TABLES as $t) {
            $this->assertFalse(Schema::hasTable($t));
        }
        $this->assertTrue(Schema::hasColumns('medicines', ['name', 'generic_name']), 'original columns untouched');

        // ---- legacy rows written by the previous version ----
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $patient = Fixtures::patient();
        $child = Fixtures::familyMember($patient);
        $self = Fixtures::appointment($patient, $doctor, $clinic, '2030-01-15', '09:00:00', 'COMPLETED');
        $kid = Fixtures::appointment($patient, $doctor, $clinic, '2030-01-15', '10:00:00', 'COMPLETED');
        DB::table('appointments')->where('id', $kid->id)->update(['family_member_id' => $child->id]);
        $dx = fn ($a, $t) => DB::table('diagnoses')->insertGetId(['appointment_id' => $a->id, 'doctor_id' => $doctor->id, 'patient_id' => $patient->id, 'diagnosis_text' => $t]);
        $dxSelf = $dx($self, 'legacy self');
        $dxKid = $dx($kid, 'legacy kid');
        $vKid = DB::table('vitals')->insertGetId(['patient_id' => $patient->id, 'appointment_id' => $kid->id, 'pulse' => 70, 'recorded_by' => $patient->user_id, 'recorded_at' => now()]);
        $vOwn = DB::table('vitals')->insertGetId(['patient_id' => $patient->id, 'appointment_id' => null, 'pulse' => 71, 'recorded_by' => $patient->user_id, 'recorded_at' => now()]);
        $ck = DB::table('care_checklist_items')->insertGetId(['appointment_id' => $kid->id, 'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'item_text' => 'legacy task', 'is_done' => 1, 'done_at' => now()]);
        $ckOpen = DB::table('care_checklist_items')->insertGetId(['appointment_id' => $self->id, 'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'item_text' => 'legacy open', 'is_done' => 0]);
        $m1 = DB::table('medicines')->insertGetId(['name' => 'Legacymol']);
        $m2 = DB::table('medicines')->insertGetId(['name' => ' LEGACYMOL ']);        // legacy duplicate
        $m3 = DB::table('medicines')->insertGetId(['name' => 'Othermol']);

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        foreach (self::NEW as $t => $cols) {
            $this->assertTrue(Schema::hasColumns($t, $cols), $t);
        }
        foreach (self::NEW_TABLES as $t) {
            $this->assertTrue(Schema::hasTable($t));
        }
        // backfill: attributed from the record's own appointment; account-holder / self-entered stay NULL; ids preserved
        $this->assertNull(DB::table('diagnoses')->where('id', $dxSelf)->value('family_member_id'));
        $this->assertSame($child->id, (int) DB::table('diagnoses')->where('id', $dxKid)->value('family_member_id'));
        $this->assertSame($child->id, (int) DB::table('vitals')->where('id', $vKid)->value('family_member_id'));
        $this->assertNull(DB::table('vitals')->where('id', $vOwn)->value('family_member_id'));
        $this->assertSame('legacy kid', DB::table('diagnoses')->where('id', $dxKid)->value('diagnosis_text'));
        // checklist backfill
        $this->assertSame('completed', DB::table('care_checklist_items')->where('id', $ck)->value('status'));
        $this->assertSame('pending', DB::table('care_checklist_items')->where('id', $ckOpen)->value('status'));
        $this->assertSame($clinic->id, (int) DB::table('care_checklist_items')->where('id', $ck)->value('clinic_id'));
        $this->assertSame($child->id, (int) DB::table('care_checklist_items')->where('id', $ck)->value('family_member_id'));
        // medicines: every legacy row kept, duplicates got unique keys, all active
        $this->assertSame(3, DB::table('medicines')->whereIn('id', [$m1, $m2, $m3])->count());
        $this->assertSame(3, DB::table('medicines')->whereIn('id', [$m1, $m2, $m3])->distinct()->count('dedupe_key'));
        $this->assertSame(3, DB::table('medicines')->whereIn('id', [$m1, $m2, $m3])->where('is_active', 1)->count());

        // second rollback/forward cycle is clean (idempotent) and keeps the legacy rows
        DB::table('care_checklist_items')->where('id', $ckOpen)->update(['category' => 'administrative']);
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => 11, '--force' => true]));
        $this->assertSame('other', DB::table('care_checklist_items')->where('id', $ckOpen)->value('category'), 'new enum value folded back, row kept');
        $this->assertSame(3, DB::table('medicines')->whereIn('id', [$m1, $m2, $m3])->count());
        $this->assertSame('legacy kid', DB::table('diagnoses')->where('id', $dxKid)->value('diagnosis_text'));
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
    }

    public function test_new_foreign_keys_and_unique_indexes_exist_and_family_fks_restrict_deletion(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $fk = fn (string $t, string $c) => DB::selectOne('SELECT rc.delete_rule d FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints rc ON rc.constraint_name = k.constraint_name AND rc.constraint_schema = k.table_schema WHERE k.table_schema = DATABASE() AND k.table_name = ? AND k.column_name = ? AND k.referenced_table_name IS NOT NULL', [$t, $c]);
        foreach (['vitals', 'diagnoses', 'prescriptions', 'consultation_notes', 'care_checklist_items', 'patient_visible_notes'] as $t) {
            $this->assertSame('RESTRICT', $fk($t, 'family_member_id')->d, "$t.family_member_id must RESTRICT (never SET NULL)");
        }
        $uniq = fn (string $t, string $i) => DB::selectOne('SELECT COUNT(*) c FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? AND non_unique = 0', [$t, $i])->c > 0;
        $this->assertTrue($uniq('medicines', 'uq_medicines_dedupe'));
        $this->assertTrue($uniq('patient_visible_notes', 'uq_pvn_appt_doctor'));

        $patient = Fixtures::patient();
        $child = Fixtures::familyMember($patient);
        DB::table('vitals')->insert(['patient_id' => $patient->id, 'family_member_id' => $child->id, 'pulse' => 70, 'recorded_by' => $patient->user_id, 'recorded_at' => now()]);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('family_members')->where('id', $child->id)->delete();      // would orphan / re-attribute clinical data: refused
    }
}
