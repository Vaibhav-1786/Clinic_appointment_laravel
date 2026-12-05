<?php

namespace Tests\Feature\PatientServices;

use App\Models\PatientConsent;
use App\Models\PatientConsentEvent;
use App\Models\SecondOpinionRequest;
use App\Models\SosAlert;
use App\Services\PatientExtras\ConsentService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;
use Tests\Support\M10Fixtures;
use Tests\TestCase;

/**
 * Real concurrency for Milestone 10: every operation runs in its OWN PHP process with its OWN database connection (tests/Support/m10_worker.php),
 * released together by a start barrier, with a pause inside the transaction. Assertions read committed rows. Group: concurrency.
 */
#[\PHPUnit\Framework\Attributes\Group('concurrency')]
class ConcurrentMilestone10Test extends TestCase
{
    use DatabaseTruncation;

    /** Migration-seeded reference data must survive truncation: RefreshDatabase migrates only once per process. */
    protected array $exceptTables = ['permissions', 'role_permissions', 'tax_categories'];

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    private function runWorkers(array $jobs, float $startIn = 5.0, int $pauseMs = 250): array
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
            $job += ['start_at' => $startAt, 'pause_ms' => $pauseMs];
            $p = proc_open([PHP_BINARY, base_path('tests/Support/m10_worker.php'), base64_encode(json_encode($job))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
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
            $this->assertArrayNotHasKey('error', $d, "worker $i errored: ".json_encode($d));
            $out[$i] = $d;
        }

        return $out;
    }

    public function test_withdrawal_racing_with_record_access_is_consistent(): void
    {
        $w = M10Fixtures::world();
        $doctor = Fixtures::doctor(Fixtures::clinic());
        $c = app(ConsentService::class)->grant($w['patient'], $w['patient']->user, ['purpose' => 'medical_record_sharing', 'categories' => ['prescription'], 'recipient_doctor_id' => $doctor->id]);
        $base = ['consent_id' => $c->id, 'user_id' => $doctor->user_id];

        $r = $this->runWorkers([
            $base + ['op' => 'access', 'delay_ms' => 0],                                                      // in flight while the withdrawal arrives
            $base + ['op' => 'access', 'delay_ms' => 60],
            ['op' => 'withdraw', 'consent_id' => $c->id, 'user_id' => $w['patient']->user_id, 'delay_ms' => 120],
            $base + ['op' => 'access', 'delay_ms' => 3500],                                                   // well after the withdrawal committed
        ], 5.0, 300);

        $this->assertSame('WITHDRAWN', $c->refresh()->status);
        $this->assertTrue($r[3]['ok'] && $r[3]['allowed'] === false, 'access after the withdrawal committed must be refused');
        $withdrawnId = PatientConsentEvent::where('consent_id', $c->id)->where('event', 'WITHDRAWN')->value('id');
        $this->assertNotNull($withdrawnId);
        $this->assertSame(1, PatientConsentEvent::where('consent_id', $c->id)->where('event', 'WITHDRAWN')->count());
        $late = PatientConsentEvent::where('consent_id', $c->id)->where('event', 'ACCESSED')->where('id', '>', $withdrawnId)->count();
        $this->assertSame(0, $late, 'no read was recorded after the withdrawal: reads either finished first or were refused');
        $this->assertSame(true, $r[0]['allowed'], 'a read that began before the withdrawal is allowed to finish (documented in-flight limit)');
    }

    public function test_five_duplicate_second_opinion_submissions_create_one_request_and_one_consent(): void
    {
        $w = M10Fixtures::world();
        $target = Fixtures::doctor(Fixtures::clinic());
        $payload = ['appointment_id' => $w['appt']->id, 'target_doctor_id' => $target->id, 'reason' => 'Please review my treatment plan carefully.', 'records' => ['prescription:'.$w['rx']->id], 'consent' => '1'];

        $r = $this->runWorkers(array_fill(0, 5, ['op' => 'submit_second_opinion', 'patient_id' => $w['patient']->id, 'user_id' => $w['patient']->user_id, 'payload' => $payload]));

        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['created'])));
        $this->assertSame(1, SecondOpinionRequest::count());
        $this->assertSame(1, PatientConsent::count());
        $this->assertSame(1, DB::table('second_opinion_records')->count());
    }

    public function test_five_simultaneous_sos_requests_create_one_open_request(): void
    {
        $w = M10Fixtures::world();
        Fixtures::receptionist($w['clinic']);
        $r = $this->runWorkers(array_fill(0, 5, ['op' => 'sos', 'patient_id' => $w['patient']->id, 'user_id' => $w['patient']->user_id]));

        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['created'])));
        $this->assertSame(1, SosAlert::count());
        $this->assertSame(1, DB::table('sos_alert_events')->where('event', 'CREATED')->count());
        $this->assertSame(1, DB::table('notifications')->where('type', 'sos_created')->count(), 'staff notified once');
    }

    public function test_duplicate_notification_delivery_attempts_store_one_delivery(): void
    {
        $user = Fixtures::user('patient');
        $this->runWorkers(array_fill(0, 5, ['op' => 'deliver', 'user_id' => $user->id]));

        $this->assertSame(1, DB::table('notification_deliveries')->where('subject_type', 'extras_notice')->where('subject_id', 424242)->where('channel', 'in_app')->count());
        $this->assertSame(1, DB::table('notifications')->where('user_id', $user->id)->where('type', 'extras_notice')->count());
    }
}
