<?php

namespace Tests\Feature\OpdQueue;

use App\Models\Appointment;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\OpdQueueEntry;
use App\Models\AppointmentReminder;
use App\Services\Queue\OpdQueueService;
use App\Services\Reminders\ReminderService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;
use Tests\Support\QueueFixtures as Q;
use Tests\TestCase;

/**
 * Real concurrency for Milestone 8: every operation runs in its OWN PHP process with its OWN database connection, released together by a
 * start barrier, with a pause inside the transaction. Assertions read committed rows. Group: concurrency.
 * NOTE: run on MariaDB 10.11 in development; the locking (SELECT ... FOR UPDATE, INSERT IGNORE) must be re-run on the MySQL 8 used in production.
 */
#[\PHPUnit\Framework\Attributes\Group('concurrency')]
class ConcurrentOpdTest extends TestCase
{
    use DatabaseTruncation;

    /** Migration-seeded reference data must survive truncation: RefreshDatabase migrates only once per process. */
    protected array $exceptTables = ['permissions', 'role_permissions', 'tax_categories'];

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    private function runWorkers(array $jobs, float $startIn = 6.0, int $pauseMs = 250): array
    {
        $db = config('database.connections.mysql');
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'mysql', 'DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'],
            'DB_DATABASE' => $db['database'], 'DB_USERNAME' => $db['username'], 'DB_PASSWORD' => (string) $db['password'], 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'LOG_CHANNEL' => 'stderr', 'LOG_LEVEL' => 'critical',
        ]);
        $startAt = microtime(true) + $startIn;
        $procs = [];
        foreach ($jobs as $i => $job) {
            $job += ['start_at' => $startAt, 'pause_ms' => $pauseMs, 'now' => Q::now()->toIso8601String()];
            $p = proc_open([PHP_BINARY, base_path('tests/Support/concurrent_worker.php'), base64_encode(json_encode($job))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($p);
            $procs[$i] = [$p, $pipes];
        }
        $out = [];
        foreach ($procs as $i => [$p, $pipes]) {
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($p);
            $d = json_decode($stdout, true);
            $this->assertIsArray($d, "worker $i: no JSON. stdout=[$stdout] stderr=[".substr($stderr, 0, 400).']');
            $this->assertArrayNotHasKey('fatal', $d, "worker $i crashed: ".json_encode($d));
            $out[$i] = $d;
        }

        return $out;
    }

    private function world(): array
    {
        $this->travelTo(Q::now());

        return Q::world();
    }

    public function test_simultaneous_check_ins_of_different_patients_get_distinct_consecutive_tokens(): void
    {
        $w = $this->world();
        $jobs = [];
        for ($i = 0; $i < 5; $i++) {
            $a = Q::appt($w, Fixtures::patient(), sprintf('%02d:%02d:00', 9 + intdiv($i * 15, 60), ($i * 15) % 60));
            $jobs[] = ['op' => 'opd_checkin', 'actor_user_id' => $w['rec']->user_id, 'appointment_id' => $a->id];
        }
        $r = $this->runWorkers($jobs);
        $this->assertSame(5, count(array_filter($r, fn ($x) => $x['ok'])), json_encode($r));
        $nums = OpdQueueEntry::query()->where('doctor_id', $w['doctor']->id)->orderBy('token_number')->pluck('token_number')->map(fn ($n) => (int) $n)->all();
        $this->assertSame([1, 2, 3, 4, 5], $nums, 'no gap and no duplicate');
        $this->assertSame(5, Appointment::query()->where('status', 'CHECKED_IN')->count());
        $this->assertSame(5, (int) DB::table('opd_token_counters')->value('last_number'));
    }

    public function test_the_same_appointment_checked_in_five_times_at_once_gets_exactly_one_token(): void
    {
        $w = $this->world();
        $a = Q::appt($w);
        $jobs = array_fill(0, 5, ['op' => 'opd_checkin', 'actor_user_id' => $w['rec']->user_id, 'appointment_id' => $a->id]);
        $r = $this->runWorkers($jobs);
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'])), json_encode($r));
        $this->assertSame(1, OpdQueueEntry::query()->where('appointment_id', $a->id)->count());
        $this->assertSame(1, (int) DB::table('opd_token_counters')->value('last_number'), 'a refused attempt must not burn a number');
    }

    public function test_simultaneous_walk_ins_and_check_ins_share_one_sequence_without_double_booking(): void
    {
        $w = $this->world();
        $a = Q::appt($w, Fixtures::patient(), '09:00:00');
        $p1 = Fixtures::patient();
        $p2 = Fixtures::patient();
        $r = $this->runWorkers([
            ['op' => 'opd_checkin', 'actor_user_id' => $w['rec']->user_id, 'appointment_id' => $a->id],
            ['op' => 'opd_walkin', 'actor_user_id' => $w['rec']->user_id, 'clinic_id' => $w['clinic']->id, 'doctor_id' => $w['doctor']->id, 'patient_id' => $p1->id],
            ['op' => 'opd_walkin', 'actor_user_id' => $w['rec']->user_id, 'clinic_id' => $w['clinic']->id, 'doctor_id' => $w['doctor']->id, 'patient_id' => $p2->id],
            ['op' => 'opd_walkin', 'actor_user_id' => $w['rec']->user_id, 'clinic_id' => $w['clinic']->id, 'doctor_id' => $w['doctor']->id, 'name' => 'Fictional Visitor'],
        ]);
        $this->assertSame(4, count(array_filter($r, fn ($x) => $x['ok'])), json_encode($r));
        $this->assertSame([1, 2, 3, 4], OpdQueueEntry::query()->orderBy('token_number')->pluck('token_number')->map(fn ($n) => (int) $n)->all());
        $dupes = Appointment::query()->selectRaw('appointment_time, COUNT(*) c')->where('doctor_id', $w['doctor']->id)->whereIn('status', ['CONFIRMED', 'CHECKED_IN'])->groupBy('appointment_time')->having('c', '>', 1)->count();
        $this->assertSame(0, $dupes, 'no two active appointments share a slot');
    }

    public function test_the_same_walk_in_patient_registered_twice_at_once_gets_one_token(): void
    {
        $w = $this->world();
        $p = Fixtures::patient();
        $job = ['op' => 'opd_walkin', 'actor_user_id' => $w['rec']->user_id, 'clinic_id' => $w['clinic']->id, 'doctor_id' => $w['doctor']->id, 'patient_id' => $p->id];
        $r = $this->runWorkers([$job, $job, $job]);
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'])), json_encode($r));
        $this->assertSame(1, OpdQueueEntry::query()->where('patient_id', $p->id)->count());
        $this->assertSame(1, Appointment::query()->where('patient_id', $p->id)->count());
    }

    public function test_two_calls_of_next_never_call_the_same_patient_nor_two_at_once(): void
    {
        $w = $this->world();
        foreach ([0, 1, 2] as $i) {
            app(OpdQueueService::class)->checkIn(Q::appt($w, Fixtures::patient(), sprintf('09:%02d:00', $i * 15)), $w['rec']->user);
        }
        $job = ['op' => 'opd_call_next', 'actor_user_id' => $w['doctor']->user_id, 'doctor_id' => $w['doctor']->id, 'clinic_id' => $w['clinic']->id];
        $r = $this->runWorkers([$job, $job, $job]);
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'])), json_encode($r));
        $this->assertSame(1, OpdQueueEntry::query()->where('status', 'Called')->count());
        $this->assertSame(2, OpdQueueEntry::query()->where('status', 'Waiting')->count());
    }

    public function test_the_same_notification_delivered_by_five_processes_is_created_once(): void
    {
        $w = $this->world();
        $job = ['op' => 'deliver', 'actor_user_id' => $w['rec']->user_id, 'user_id' => $w['patient']->user_id, 'subject_id' => 77];
        $r = $this->runWorkers(array_fill(0, 5, $job), 6.0, 120);
        $this->assertSame(5, count(array_filter($r, fn ($x) => $x['ok'])), json_encode($r));
        $this->assertSame(1, Notification::query()->where('user_id', $w['patient']->user_id)->where('type', 'race_test')->count());
        $this->assertSame(2, NotificationDelivery::query()->where('subject_type', 'race')->count(), 'one in-app and one e-mail row');
    }

    public function test_escalation_run_by_several_schedulers_at_once_creates_one_task(): void
    {
        $w = $this->world();
        $this->travelTo(Q::now('04:00'));
        $a = Q::appt($w, null, '09:00:00');
        [$rem] = app(ReminderService::class)->claim($a, 'UPCOMING');
        $rem->forceFill(['status' => 'SENT', 'sent_at' => Q::now('01:00')->utc()])->save();
        $jobs = array_fill(0, 4, ['op' => 'reminder_escalate', 'actor_user_id' => $w['rec']->user_id, 'now' => Q::now('04:00')->toIso8601String()]);
        $r = $this->runWorkers($jobs, 6.0, 120);
        $this->assertSame(4, count(array_filter($r, fn ($x) => $x['ok'])), json_encode($r));
        $this->assertSame(1, AppointmentReminder::query()->where('appointment_id', $a->id)->where('kind', 'ESCALATION')->count());
        $this->assertSame(1, Notification::query()->where('user_id', $w['patient']->user_id)->where('type', 'appointment_escalation')->count());
        $this->assertSame(1, array_sum(array_column($r, 'escalated')), 'exactly one scheduler did the work');
    }
}
