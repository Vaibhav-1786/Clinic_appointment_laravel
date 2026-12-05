<?php

namespace Tests\Feature\ClinicalRecords;

use App\Models\ConsultationNote;
use App\Models\Prescription;
use App\Services\Clinical\PrescriptionService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\ClinicalFixtures;
use Tests\TestCase;

/**
 * Real concurrency for the clinical core: each operation runs in its OWN PHP process with its OWN MySQL connection,
 * released together by a start barrier (same harness idea as ConcurrentBookingTest). A pause is injected inside the
 * transaction on Prescription updates so a missing row lock would make the race near-certain.
 * Commits real rows, then truncates the test database. Group: concurrency.
 */
#[\PHPUnit\Framework\Attributes\Group('concurrency')]
class ConcurrentClinicalTest extends TestCase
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
            $job += ['start_at' => $startAt, 'pause_ms' => $pauseMs];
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

    public function test_five_simultaneous_finalize_requests_issue_the_prescription_exactly_once(): void
    {
        [, $doctor, , $appt] = ClinicalFixtures::visit();
        $rx = ClinicalFixtures::draft($appt, $doctor, ['Paracetamol', 'Cetirizine']);
        $jobs = array_fill(0, 5, ['op' => 'rx_finalize', 'prescription_id' => $rx->id, 'doctor_id' => $doctor->id, 'actor_user_id' => $doctor->user_id]);

        $r = $this->runWorkers($jobs);
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'] ?? false)), 'exactly one finalize must win: '.json_encode($r));
        foreach ($r as $x) {
            if (! ($x['ok'] ?? false)) {
                $this->assertSame(409, $x['status'], json_encode($x));
            }
        }
        $rx->refresh();
        $this->assertSame('finalized', $rx->status);
        $this->assertSame('ok', app(PrescriptionService::class)->verifyIntegrity($rx));
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'PRESCRIPTION_FINALIZED')->count(), 'one finalization, one audit entry');
    }

    public function test_items_cannot_slip_in_while_or_after_the_prescription_is_finalized(): void
    {
        [, $doctor, , $appt] = ClinicalFixtures::visit();
        $rx = ClinicalFixtures::draft($appt, $doctor, ['Paracetamol']);
        $base = ['prescription_id' => $rx->id, 'doctor_id' => $doctor->id, 'actor_user_id' => $doctor->user_id];
        $jobs = [$base + ['op' => 'rx_finalize']];
        foreach (['Alpha', 'Beta', 'Gamma'] as $n) {
            $jobs[] = $base + ['op' => 'rx_add_item', 'name' => $n];
        }

        $r = $this->runWorkers($jobs);
        $this->assertTrue($r[0]['ok'] ?? false, json_encode($r[0]));
        $rx->refresh();
        // Whatever interleaving happened, the hash must describe exactly the items that exist (no item added after hashing).
        $this->assertSame('ok', app(PrescriptionService::class)->verifyIntegrity($rx), 'hash/items mismatch: an item slipped in around finalization');
        $accepted = count(array_filter(array_slice($r, 1), fn ($x) => $x['ok'] ?? false));
        $this->assertSame(1 + $accepted, $rx->prescriptionItems()->count());
        foreach (array_slice($r, 1) as $x) {
            if (! ($x['ok'] ?? false)) {
                $this->assertSame(409, $x['status'], json_encode($x));
            }
        }
    }

    public function test_simultaneous_start_prescription_requests_share_one_draft(): void
    {
        [, $doctor, , $appt] = ClinicalFixtures::visit();
        $jobs = array_fill(0, 4, ['op' => 'rx_draft', 'appointment_id' => $appt->id, 'doctor_id' => $doctor->id, 'actor_user_id' => $doctor->user_id]);
        $r = $this->runWorkers($jobs);
        $this->assertSame(1, Prescription::count(), 'two tabs must not create two drafts');
        $this->assertCount(1, array_unique(array_column($r, 'prescription_id')));
    }

    public function test_two_simultaneous_cancellations_cancel_once(): void
    {
        [, $doctor, , $appt] = ClinicalFixtures::visit();
        $rx = ClinicalFixtures::draft($appt, $doctor, ['Paracetamol']);
        app(PrescriptionService::class)->finalize($rx, $doctor, $doctor->user);
        $jobs = array_fill(0, 3, ['op' => 'rx_cancel', 'prescription_id' => $rx->id, 'doctor_id' => $doctor->id, 'actor_user_id' => $doctor->user_id]);
        $r = $this->runWorkers($jobs);
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'] ?? false)), json_encode($r));
        $this->assertSame('cancelled', $rx->fresh()->status);
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'PRESCRIPTION_CANCELLED')->count());
    }

    public function test_simultaneous_first_saves_of_a_note_create_one_note(): void
    {
        [, $doctor, , $appt] = ClinicalFixtures::visit();
        $jobs = [];
        foreach (['one', 'two', 'three'] as $t) {
            $jobs[] = ['op' => 'note_save', 'appointment_id' => $appt->id, 'doctor_id' => $doctor->id, 'actor_user_id' => $doctor->user_id, 'text' => $t];
        }
        $r = $this->runWorkers($jobs);
        $this->assertSame(1, ConsultationNote::count(), 'UNIQUE(appointment_id) + row lock: exactly one note: '.json_encode($r));
        $this->assertSame(3, count(array_filter($r, fn ($x) => $x['ok'] ?? false)), 'all saves succeed (last writer wins): '.json_encode($r));
    }
}
