<?php

namespace Tests\Feature\Database;

use App\Models\Appointment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use ReflectionMethod;
use Tests\Support\Fixtures;
use Tests\TestCase;

class ModelRelationshipsTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<class-string<Model>> */
    private function models(): array
    {
        $out = [];
        foreach (glob(app_path('Models/*.php')) as $file) {
            if (basename($file, '.php') === 'DoctorDeskActor') {
                continue;   // unsaved Receptionist subclass for the doctor-managed front desk: no table of its own
            }
            $out[] = 'App\\Models\\'.basename($file, '.php');
        }

        return $out;
    }

    public function test_there_is_one_model_per_table_and_each_table_exists(): void
    {
        $models = $this->models();
        $this->assertCount(89, $models);   // (Feedback, Medicine Reminders, No-show Risk, Recurring, Lab, Vaccination, Triage and Forecast models were removed: -12 vs. 101.) (Admin Performance, Healthcare Map, Billing Settings UI and Campaign feature models were removed: -5 vs. the previous 106.) 4 in the M6 completion (care_checklist_events, cross_clinic_access_logs, patient_visible_notes, patient_visible_note_events) + 1 in Milestone 11 (account_recovery_tokens; the AI assistant models were removed) + 5 in Milestone 10 (medicine_reminder_schedules, patient_consents, patient_consent_events, second_opinion_records, sos_alert_events) + 80 original tables + 4 added in Milestone 4 + 1 in Milestone 6 + 4 in Milestone 7 (tax_categories, billing_settings, invoice_events, billing_approvals) + 8 in Milestone 8 (opd_queue_history, appointment_reminders, notification_deliveries, notification_delivery_attempts, notification_user_settings, notification_campaigns, notification_campaign_recipients, no_show_risk_snapshots; opd_token_counters is written by raw SQL and has no model)

        $tables = [];
        foreach ($models as $class) {
            $table = (new $class)->getTable();
            $tables[] = $table;
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table} for {$class}");
        }
        $this->assertCount(89, array_unique($tables), 'Two models point at the same table');
    }

    public function test_every_declared_relationship_uses_real_columns_and_a_real_related_table(): void
    {
        $checked = 0;
        foreach ($this->models() as $class) {
            $model = new $class;
            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
                if ($m->class !== $class || $m->getNumberOfParameters() > 0) {
                    continue;
                }
                $type = (string) $m->getReturnType();
                if (! in_array($type, [BelongsTo::class, HasMany::class, HasOne::class], true)) {
                    continue;
                }
                $rel = $model->{$m->name}();
                $related = $rel->getRelated();
                $this->assertTrue(Schema::hasTable($related->getTable()), "{$class}::{$m->name} related table missing");
                if ($rel instanceof BelongsTo) {
                    $this->assertTrue(Schema::hasColumn($model->getTable(), $rel->getForeignKeyName()), "{$class}::{$m->name} FK column");
                    $this->assertTrue(Schema::hasColumn($related->getTable(), $rel->getOwnerKeyName()), "{$class}::{$m->name} owner key");
                } else {
                    $this->assertTrue(Schema::hasColumn($related->getTable(), $rel->getForeignKeyName()), "{$class}::{$m->name} FK column");
                }
                $checked++;
            }
        }
        $this->assertGreaterThan(200, $checked);
    }

    public function test_relationships_return_real_rows(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $patient = Fixtures::patient();
        $appt = Fixtures::appointment($patient, $doctor, $clinic);

        $this->assertTrue($appt->patient->is($patient));
        $this->assertTrue($appt->doctor->is($doctor));
        $this->assertTrue($appt->clinic->is($clinic));
        $this->assertTrue($patient->user->is($patient->user));
        $this->assertSame('patient', $patient->user->role);
        $this->assertTrue($doctor->user->doctor->is($doctor));
        $this->assertCount(1, $patient->appointments);
        $this->assertCount(1, $clinic->clinicDoctors);
    }

    public function test_user_secrets_are_hidden_and_role_is_not_mass_assignable(): void
    {
        $user = Fixtures::user('patient');
        $this->assertArrayNotHasKey('password_hash', $user->toArray());
        $this->assertArrayNotHasKey('reset_token', $user->toArray());

        $fresh = new \App\Models\User(['email' => 'x@example.test', 'role' => 'admin', 'is_active' => false, 'password_hash' => 'x']);
        $this->assertNull($fresh->role, 'role must not be mass-assignable');
        $this->assertNull($fresh->password_hash);
        $this->assertSame('password_hash', $fresh->getAuthPasswordName());
    }
}
