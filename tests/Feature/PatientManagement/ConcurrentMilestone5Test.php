<?php

namespace Tests\Feature\PatientManagement;

use App\Models\Appointment;
use App\Models\AppointmentRequest;
use App\Services\Appointments\BookingService;
use App\Services\Appointments\ClinicTime;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Real concurrency for the Milestone 5 flows (separate PHP processes + separate MySQL connections, start barrier,
 * a pause injected inside the transaction). Reuses the worker from Milestone 4. Group: concurrency.
 * Same caveat: one machine, 1 vCPU, MySQL 8.0.46 - a correctness test, not a load test.
 */
#[\PHPUnit\Framework\Attributes\Group('concurrency')]
class ConcurrentMilestone5Test extends TestCase
{
    use DatabaseTruncation;

    /** Migration-seeded reference data must survive truncation: RefreshDatabase migrates only once per process. */
    protected array $exceptTables = ['permissions', 'role_permissions', 'tax_categories'];

    private string $mon;
    private string $mon2;
    private string $mon3;

    protected function setUp(): void
    {
        parent::setUp();
        $base = ClinicTime::today()->next(\Carbon\CarbonInterface::MONDAY)->addWeek();
        [$this->mon, $this->mon2, $this->mon3] = [$base->toDateString(), $base->addWeek()->toDateString(), $base->addWeeks(2)->toDateString()];
    }

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    private function run_(array $jobs, float $startIn = 6.0, int $pauseMs = 150): array
    {
        $db = config('database.connections.mysql');
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'mysql', 'DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'],
            'DB_DATABASE' => $db['database'], 'DB_USERNAME' => $db['username'], 'DB_PASSWORD' => (string) $db['password'],
            'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'LOG_CHANNEL' => 'stderr', 'LOG_LEVEL' => 'critical',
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
            $this->assertIsArray($d, "worker $i: [$stdout] [".substr($stderr, 0, 400).']');
            $this->assertArrayNotHasKey('fatal', $d, "worker $i crashed: ".json_encode($d));
            $out[$i] = $d;
        }

        return $out;
    }

    private function noOverlap(int $doctorId): void
    {
        $rows = Appointment::where('doctor_id', $doctorId)->holdingSlot()->get();
        foreach ($rows as $x) {
            foreach ($rows as $y) {
                if ($x->id < $y->id && $x->appointment_date->toDateString() === $y->appointment_date->toDateString()) {
                    $this->assertFalse($x->appointment_time < $y->end_time && $x->end_time > $y->appointment_time, "overlap #{$x->id}/#{$y->id}");
                }
            }
        }
    }

    public function test_six_receptionist_phone_bookings_for_one_slot_confirm_exactly_one_and_leave_no_orphans(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $jobs = [];
        for ($i = 0; $i < 6; $i++) {
            $p = Fixtures::livesWhereClinicIs(Fixtures::patient(), $clinic);
            $jobs[] = ['op' => 'phone_book', 'actor_user_id' => $rec->user_id, 'receptionist_id' => $rec->id, 'clinic_id' => $clinic->id, 'patient_id' => $p->id, 'doctor_id' => $doctor->id, 'date' => $this->mon, 'time' => '10:00', 'confirm' => true];
        }

        $res = $this->run_($jobs);

        $this->assertCount(1, array_filter($res, fn ($r) => $r['ok']), json_encode($res));
        foreach (array_filter($res, fn ($r) => ! $r['ok']) as $r) {
            $this->assertSame(409, $r['status']);
        }
        $this->assertSame(1, Appointment::where('doctor_id', $doctor->id)->holdingSlot()->count());
        $this->assertSame(1, AppointmentRequest::count(), 'the five losers rolled back completely: no orphan PENDING requests');
        $this->assertSame(1, AppointmentRequest::where('status', 'APPROVED')->count());
    }

    public function test_a_phone_booking_racing_the_approval_of_a_pending_request_has_one_winner(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $pending = app(BookingService::class)->createRequest($patient, $patient->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'requested_date' => $this->mon, 'requested_time' => '10:30']);
        $walkIn = Fixtures::patient();

        $res = $this->run_([
            ['op' => 'approve', 'request_id' => $pending->id, 'actor_user_id' => $rec->user_id, 'receptionist_id' => $rec->id],
            ['op' => 'phone_book', 'actor_user_id' => $rec->user_id, 'receptionist_id' => $rec->id, 'clinic_id' => $clinic->id, 'patient_id' => $walkIn->id, 'doctor_id' => $doctor->id, 'date' => $this->mon, 'time' => '10:30', 'confirm' => true],
        ]);

        $this->assertCount(1, array_filter($res, fn ($r) => $r['ok']), json_encode($res));
        $this->assertSame(1, Appointment::where('appointment_time', '10:30:00')->holdingSlot()->count());
        $this->noOverlap($doctor->id);
    }

    public function test_parallel_phone_bookings_for_the_same_patient_and_time_do_not_duplicate_pending_requests(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $job = ['op' => 'phone_book', 'actor_user_id' => $rec->user_id, 'receptionist_id' => $rec->id, 'clinic_id' => $clinic->id, 'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'date' => $this->mon, 'time' => '09:30', 'confirm' => false];

        $res = $this->run_(array_fill(0, 4, $job), 6.0, 50);

        $this->assertCount(1, array_filter($res, fn ($r) => $r['ok']), json_encode($res));
        $this->assertSame(1, AppointmentRequest::count());
    }
}
