<?php

namespace Tests\Feature\PatientServices;

use App\Services\Notifications\NotificationDispatcher;
use App\Services\PatientExtras\PatientExtrasNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Fixtures;
use Tests\Support\M10Fixtures;
use Tests\TestCase;

class Milestone10MigrationAndAutomationTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_tables_columns_and_constraints_exist(): void
    {
        foreach (['patient_consents', 'patient_consent_events', 'second_opinion_records', 'sos_alert_events'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        $this->assertTrue(Schema::hasColumns('second_opinion_requests', ['consent_id', 'open_key', 'cancelled_at', 'accepted_at']));
        $this->assertTrue(Schema::hasColumns('sos_alerts', ['acknowledged_by_user_id', 'resolved_at', 'cancelled_at', 'open_key', 'latitude', 'longitude']), 'location columns are preserved (unused)');
        $this->assertTrue(Schema::hasColumns('patient_messages', ['audio_mime', 'audio_size', 'audio_duration_seconds', 'audio_deleted_at']));
        $this->assertTrue(Schema::hasColumns('documents', ['insurance_profile_id', 'expires_on', 'mime_type', 'size_bytes']));
        $uniq = fn (string $t, string $i) => DB::selectOne('SELECT COUNT(*) c FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? AND non_unique = 0', [$t, $i])->c > 0;
        $this->assertTrue($uniq('second_opinion_requests', 'uq_secopinion_open'));
        $this->assertTrue($uniq('sos_alerts', 'uq_sos_open'));
        $this->assertSame(2, DB::selectOne("SELECT COUNT(*) c FROM information_schema.triggers WHERE trigger_schema = DATABASE() AND event_object_table = 'patient_consent_events'")->c);
    }

    /**
     * Milestone 10 itself deferred voice-to-text and family attribution. They were later delivered by the approved M6 completion phase, so the
     * original "not introduced" premise is superseded: M10's voice MESSAGES still never carry a transcript, and the M6c attribution columns now
     * exist as nullable, foreign-keyed additions (their behaviour is covered in tests/Feature/ClinicalEnhancements).
     */
    public function test_voice_messages_still_have_no_transcript_and_family_attribution_columns_are_the_m6_completion_additions(): void
    {
        $this->assertFalse(Schema::hasColumn('patient_messages', 'transcript'));
        foreach (['vitals', 'diagnoses', 'prescriptions', 'consultation_notes'] as $t) {
            $this->assertTrue(Schema::hasColumn($t, 'family_member_id'), $t);
            $this->assertSame('YES', DB::selectOne('SELECT is_nullable n FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$t, 'family_member_id'])->n);
            // Foreign-keyed to family_members and RESTRICT (never SET NULL: that would silently re-attribute a relative's record to the account holder).
            $rule = DB::selectOne('SELECT rc.delete_rule d FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints rc ON rc.constraint_name = k.constraint_name AND rc.constraint_schema = k.table_schema WHERE k.table_schema = DATABASE() AND k.table_name = ? AND k.column_name = ? AND k.referenced_table_name = ?', [$t, 'family_member_id', 'family_members']);
            $this->assertSame('RESTRICT', $rule->d ?? null, "$t.family_member_id must be a RESTRICT foreign key");
        }
    }

    public function test_the_scheduler_registers_the_milestone_10_jobs(): void
    {
        Artisan::call('schedule:list');
        $out = Artisan::output();
        foreach (['voice:prune', 'insurance-docs:notify-expiry'] as $c) {
            $this->assertStringContainsString($c, $out);
        }
        $this->assertStringNotContainsString('medicine-reminders:run', $out);
    }

    public function test_a_notification_failure_never_breaks_the_caller(): void
    {
        $this->mock(NotificationDispatcher::class)->shouldReceive('deliver')->andThrow(new \RuntimeException('smtp down'));
        $r = app(PatientExtrasNotifier::class)->to(Fixtures::user('patient')->id, null, 'reminder', 'extras_notice', 'T', ['x']);
        $this->assertSame('FAILED', $r['in_app']);
    }

    public function test_the_other_voice_and_insurance_commands_run(): void
    {
        $this->artisan('voice:prune')->assertSuccessful();
        $this->artisan('insurance-docs:notify-expiry')->assertSuccessful();
    }

    public function test_every_milestone_10_route_requires_authentication_and_csrf_on_writes(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'patient/') && preg_match('#reminders|consents|second-opinions|sos|voice-messages|insurance-documents|timeline#', $r->uri())
            || preg_match('#^(doctor/second-opinions|doctor/voice-messages|receptionist/sos|voice-messages|insurance-documents)#', $r->uri()) || str_contains($r->uri(), 'insurance-documents'));
        $this->assertGreaterThan(30, $routes->count());
        foreach ($routes as $r) {
            $this->assertContains('auth', $r->gatherMiddleware(), $r->uri().' must require login');
            if (array_intersect($r->methods(), ['POST', 'PUT', 'DELETE'])) {
                $this->assertContains('web', $r->gatherMiddleware(), $r->uri());
            }
        }
    }
}
