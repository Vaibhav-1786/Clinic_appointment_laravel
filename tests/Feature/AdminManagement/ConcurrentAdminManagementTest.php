<?php

namespace Tests\Feature\AdminManagement;

use App\Models\AdminAlert;
use App\Models\ClinicDoctor;
use App\Models\DoctorApplication;
use App\Models\DoctorDocument;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\Fixtures;
use Tests\Support\QueueFixtures as Q;
use Tests\TestCase;

/**
 * Real concurrency for Milestone 9: every operation runs in its OWN PHP process with its OWN database
 * connection, released together by a start barrier, with a pause inside the transaction (see
 * tests/Support/concurrent_worker.php). Assertions read committed rows. Group: concurrency.
 */
#[\PHPUnit\Framework\Attributes\Group('concurrency')]
class ConcurrentAdminManagementTest extends TestCase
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

    public function test_five_simultaneous_attempts_to_raise_the_same_alert_create_exactly_one(): void
    {
        $jobs = array_fill(0, 5, ['op' => 'alert_raise', 'actor_user_id' => Fixtures::user('admin')->id, 'alert_type' => 'DOCUMENT_EXPIRING', 'entity_type' => 'doctor_document', 'entity_id' => 777]);

        $r = $this->runWorkers($jobs);

        // Every worker either committed cleanly (ok=true) or lost a real deadlock/duplicate race
        // (caught explicitly in the worker, not a crash) — none of them hit an unhandled fatal error.
        $created = count(array_filter($r, fn ($x) => $x['ok'] && $x['created']));
        $this->assertSame(1, $created, 'exactly one worker should have created the alert; the rest must see it already exists. Results: '.json_encode($r));
        $this->assertSame(1, AdminAlert::where('alert_type', 'DOCUMENT_EXPIRING')->where('entity_id', 777)->count());
    }

    public function test_simultaneous_approval_of_two_applications_for_the_same_doctor_and_clinic_does_not_duplicate_the_association(): void
    {
        $admin = Fixtures::user('admin');
        $clinic = Fixtures::clinic();

        // Two separate applications that both resolve to the SAME existing doctor and clinic
        // (e.g. a doctor who, through an error, submitted twice) — approving both concurrently
        // must still only ever produce one clinic_doctors row.
        $doctor = Fixtures::doctor(); // not yet associated with $clinic
        $apps = [];
        foreach ([1, 2] as $n) {
            $a = DoctorApplication::create([
                'full_name' => $doctor->full_name,
                'existing_clinic_id' => $clinic->id,
                'resulting_doctor_id' => $doctor->id,
                'status' => DoctorApplication::STATUS_PENDING,
            ]);
            foreach (['degree_certificate', 'medical_registration_certificate', 'identity_proof'] as $type) {
                DoctorDocument::create(['application_id' => $a->id, 'doc_type' => $type, 'file_path' => 'x', 'original_name' => 'x.pdf', 'status' => DoctorDocument::STATUS_VERIFIED]);
            }
            $apps[] = $a;
        }

        $jobs = [
            ['op' => 'application_approve', 'actor_user_id' => $admin->id, 'application_id' => $apps[0]->id],
            ['op' => 'application_approve', 'actor_user_id' => $admin->id, 'application_id' => $apps[1]->id],
        ];

        $r = $this->runWorkers($jobs);

        $succeeded = count(array_filter($r, fn ($x) => $x['ok']));
        $this->assertGreaterThanOrEqual(1, $succeeded, json_encode($r));
        $this->assertSame(1, ClinicDoctor::where('clinic_id', $clinic->id)->where('doctor_id', $doctor->id)->count(), 'no duplicate clinic-doctor association, whichever worker won the race');
    }
}
