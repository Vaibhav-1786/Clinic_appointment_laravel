<?php

namespace Tests\Feature\OpdQueue;

use App\Models\Notification;
use App\Models\OpdQueueEntry;
use App\Services\Queue\OpdQueueService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BillingFixtures as B;
use Tests\Support\Fixtures;
use Tests\Support\QueueFixtures as Q;
use Tests\TestCase;

class IntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_scheduler_runs_every_milestone_8_command(): void
    {
        $cmds = collect(app(Schedule::class)->events())->map(fn ($e) => (string) $e->command)->implode("\n");
        foreach (['notifications:process', 'reminders:escalate', 'opd:check-waits', 'appointments:send-reminders'] as $c) {
            $this->assertStringContainsString($c, $cmds, "$c must be scheduled");
        }
    }

    public function test_a_long_wait_alerts_reception_once_only(): void
    {
        $this->travelTo(Q::now());
        $w = Q::world();
        app(OpdQueueService::class)->checkIn(Q::appt($w, Fixtures::patient()), $w['rec']->user);
        $this->travelTo(Q::now('10:30'));
        $this->artisan('opd:check-waits')->assertSuccessful();
        $this->artisan('opd:check-waits')->assertSuccessful();
        $this->assertSame(1, Notification::query()->where('user_id', $w['rec']->user_id)->where('type', 'opd_long_wait')->count());
    }

    public function test_a_short_wait_raises_no_alert(): void
    {
        $this->travelTo(Q::now());
        $w = Q::world();
        app(OpdQueueService::class)->checkIn(Q::appt($w, Fixtures::patient()), $w['rec']->user);
        $this->artisan('opd:check-waits')->assertSuccessful();
        $this->assertSame(0, Notification::query()->where('type', 'opd_long_wait')->count());
    }

    public function test_issuing_an_invoice_notifies_the_patient_without_putting_amounts_in_the_message(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $n = Notification::query()->where('user_id', $inv->patient->user_id ?? \App\Models\Patient::find($inv->patient_id)->user_id)->where('category', 'payment')->first();
        $this->assertNotNull($n, 'the patient is told an invoice is ready');
        $this->assertSame('invoice', $n->related_type);
        $this->assertDoesNotMatchRegularExpression('/\d{3}\.\d{2}|₹|Rs\./', (string) $n->message.$n->title, 'no financial amounts in notifications');
    }

    public function test_walk_in_tokens_are_not_invoiced_until_a_real_appointment_exists(): void
    {
        $this->travelTo(Q::now('13:00'));
        $w = Q::world();
        $r = app(OpdQueueService::class)->registerWalkIn($w['rec']->user, $w['rec'], $w['clinic']->id, ['patient_id' => $w['patient']->id, 'doctor_id' => $w['doctor']->id, 'allow_unbooked' => true]);
        $this->assertNull($r['entry']->appointment_id);
        $this->assertSame(0, \App\Models\Invoice::query()->count());
    }

    public function test_milestone_6_deferred_register_and_later_milestones_are_not_touched(): void
    {
        // The Milestone 6 item that is still deferred is the licensed drug-interaction provider. At code level that means:
        // no approved vendor adapter ships with the application, and selecting 'external' without one fails closed
        // (every check reports UNAVAILABLE rather than "no interactions").
        $adapters = [];
        foreach (glob(app_path('Services/Clinical/Interactions/*.php')) as $file) {
            $class = 'App\\Services\\Clinical\\Interactions\\'.basename($file, '.php');
            if (class_exists($class) && is_subclass_of($class, \App\Services\Clinical\Interactions\InteractionAdapter::class)) {
                $adapters[] = $class;
            }
        }
        $this->assertSame([], $adapters, 'no vendor adapter may ship until a licensed provider is approved');

        config(['clinicconnect.clinical.interaction_provider' => 'external', 'clinicconnect.clinical.external_provider' => []]);
        $provider = app(\App\Services\Clinical\Interactions\InteractionProvider::class);
        $this->assertInstanceOf(\App\Services\Clinical\Interactions\UnconfiguredProvider::class, $provider);
        $this->expectException(\App\Services\Clinical\Interactions\ProviderUnavailableException::class);
        $provider->find(['a', 'b']);
    }

    public function test_the_two_legacy_reminder_tables_have_no_milestone_8_code_using_them(): void
    {
        $hits = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())) as $f) {
            if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
                $src = file_get_contents($f->getPathname());
                if (str_contains($src, 'medicine_reminder_logs') || str_contains($src, 'reminder_escalation_tasks')) {
                    $hits[] = $f->getFilename();
                }
            }
        }
        $this->assertEmpty(array_diff($hits, ['ReminderEscalationTask.php']), 'only the appointment-reminder escalation model may reference the reminder tables (the medicine reminder feature is removed)');
    }
}
