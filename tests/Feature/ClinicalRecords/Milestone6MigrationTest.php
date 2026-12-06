<?php

namespace Tests\Feature\ClinicalRecords;

use App\Models\Prescription;
use App\Services\Clinical\PrescriptionService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ClinicalFixtures;
use Tests\TestCase;

/**
 * Proves the six Milestone 6 migrations are additive and reversible, and that LEGACY clinical rows (written by the original
 * application) survive them intact. Manages its own schema (no RefreshDatabase transaction) and rebuilds a fresh schema afterwards.
 */
class Milestone6MigrationTest extends TestCase
{
    private const NEW_COLUMNS = [
        'vitals' => ['systolic', 'diastolic', 'height_cm', 'respiratory_rate', 'notes', 'recorded_by_role'],
        'diagnoses' => ['icd_code', 'is_primary', 'updated_at'],
        'prescriptions' => ['status', 'finalized_at', 'finalized_by_user_id', 'content_hash', 'interaction_status', 'interaction_snapshot', 'interaction_ack_reason', 'cancelled_at', 'cancel_reason', 'updated_at'],
        'consultation_notes' => ['status', 'signed_at', 'content_hash'],
        'medicines' => ['generic_name'],
        'drug_interactions' => ['source'],
    ];

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);   // leave a clean, fully migrated schema for whatever runs next
        parent::tearDown();
    }

    public function test_rollback_removes_only_the_new_columns_and_migrate_restores_them_and_legacy_rows_are_preserved(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => 45, '--force' => true]));   // 45 = the patient terms consent migration (135) + the 2 onboarding migrations + the 5 M6-completion migrations + the 1 clinic-workflow migration + the 3 Milestone 11 + the 7 Milestone 10 + the 3 Milestone 9 + the 6 Milestone 8 + the 8 Milestone 7 migrations (rolled back first) + the 6 Milestone 6 migrations under test

        foreach (self::NEW_COLUMNS as $table => $cols) {
            foreach ($cols as $c) {
                $this->assertFalse(Schema::hasColumn($table, $c), "$table.$c should be gone after rollback");
            }
        }
        $this->assertFalse(Schema::hasTable('consultation_note_addenda'));
        foreach (['vitals' => ['blood_pressure', 'pulse', 'temperature_f', 'blood_sugar', 'weight_kg', 'spo2'], 'prescriptions' => ['diagnosis_text', 'notes', 'prescription_date'], 'consultation_notes' => ['chief_complaint', 'source']] as $t => $cols) {
            foreach ($cols as $c) {
                $this->assertTrue(Schema::hasColumn($t, $c), "original column $t.$c must survive rollback");
            }
        }

        // ---- legacy rows written the way the ORIGINAL application did (raw SQL, old columns only) ----
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit('COMPLETED');
        $rxId = DB::table('prescriptions')->insertGetId(['appointment_id' => $appt->id, 'doctor_id' => $doctor->id, 'patient_id' => $patient->id, 'clinic_id' => $clinic->id,
            'diagnosis_text' => 'Legacy dx', 'notes' => 'Legacy notes', 'prescription_date' => '2029-12-01', 'created_at' => '2029-12-01 10:00:00']);
        DB::table('prescription_items')->insert(['prescription_id' => $rxId, 'medicine_name' => 'Legacy Drug', 'dosage' => '1 tab', 'quantity' => 3]);
        DB::table('vitals')->insert(['patient_id' => $patient->id, 'appointment_id' => $appt->id, 'recorded_by' => $doctor->user_id, 'blood_pressure' => '118/76', 'pulse' => 70, 'recorded_at' => '2029-12-01 09:00:00']);
        DB::table('diagnoses')->insert(['appointment_id' => $appt->id, 'doctor_id' => $doctor->id, 'patient_id' => $patient->id, 'diagnosis_text' => 'Legacy diagnosis']);
        DB::table('consultation_notes')->insert(['appointment_id' => $appt->id, 'doctor_id' => $doctor->id, 'patient_id' => $patient->id, 'chief_complaint' => 'Legacy complaint', 'source' => 'typed']);
        $nullRxId = DB::table('prescriptions')->insertGetId(['appointment_id' => $appt->id, 'doctor_id' => $doctor->id, 'patient_id' => $patient->id, 'clinic_id' => $clinic->id,
            'diagnosis_text' => 'No created_at', 'prescription_date' => '2029-11-15', 'created_at' => null]);
        $before = DB::table('prescription_items')->where('prescription_id', $rxId)->first();

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        foreach (self::NEW_COLUMNS as $table => $cols) {
            foreach ($cols as $c) {
                $this->assertTrue(Schema::hasColumn($table, $c), "$table.$c should exist after migrate");
            }
        }
        $rx = Prescription::findOrFail($rxId);
        $this->assertSame('finalized', $rx->status, 'a legacy prescription was final when created');
        $this->assertSame('2029-12-01 10:00:00', $rx->finalized_at->format('Y-m-d H:i:s'));
        $nullRx = Prescription::findOrFail($nullRxId);
        $this->assertSame('finalized', $nullRx->status);
        $this->assertSame('2029-11-15 00:00:00', $nullRx->finalized_at?->format('Y-m-d H:i:s'), 'legacy row without created_at falls back to its prescription date');
        $this->assertNull($rx->content_hash);
        $this->assertSame('Legacy dx', $rx->diagnosis_text);
        $this->assertSame('legacy', $this->app->make(PrescriptionService::class)->verifyIntegrity($rx));
        $this->assertEquals($before, DB::table('prescription_items')->where('prescription_id', $rxId)->first(), 'items untouched');
        $this->assertSame('118/76', DB::table('vitals')->value('blood_pressure'));
        $this->assertNull(DB::table('vitals')->value('systolic'));
        $this->assertSame(0, (int) DB::table('diagnoses')->value('is_primary'));
        $this->assertSame('draft', DB::table('consultation_notes')->value('status'), 'legacy notes stay editable');
        $this->assertSame('Legacy complaint', DB::table('consultation_notes')->value('chief_complaint'));

        // a legacy finalized prescription is just as immutable as a new one
        $this->expectException(\App\Exceptions\ClinicalIntegrityException::class);
        $rx->fill(['notes' => 'rewritten'])->save();
    }

    public function test_new_prescriptions_default_to_draft_and_foreign_keys_cascade_as_designed(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $this->assertSame('draft', DB::table('prescriptions')->where('id', ClinicalFixtures::draft($appt, $doctor, ['x'])->id)->value('status'));
        $fk = DB::select("select delete_rule as rule from information_schema.referential_constraints where constraint_schema = database() and constraint_name = 'fk_cna_note'");
        $this->assertSame('CASCADE', $fk[0]->rule);
    }
}
