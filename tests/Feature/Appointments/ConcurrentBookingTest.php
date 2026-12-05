<?php

namespace Tests\Feature\Appointments;

use App\Models\Appointment;
use App\Models\AppointmentRequest;
use App\Models\AppointmentWaitlistEntry;
use App\Services\Appointments\BookingService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Real concurrency: every operation runs in its OWN PHP PROCESS with its OWN MySQL CONNECTION,
 * released together by a start barrier, against the real MySQL test database.
 *
 * It cannot use RefreshDatabase (a rolled-back transaction would hide the rows from other processes),
 * so it commits real rows and truncates every table afterwards. Runs only on a "*_test" database.
 *
 * Group: concurrency  (vendor/bin/phpunit --group concurrency)
 * NOTE: these prove behaviour on the machine they run on. On a 1-CPU machine the processes interleave
 * through the OS scheduler and MySQL's locks; this is a correctness test, not a load test.
 */
#[\PHPUnit\Framework\Attributes\Group('concurrency')]
class ConcurrentBookingTest extends TestCase
{
    use DatabaseTruncation;

    /** Migration-seeded reference data must survive truncation: RefreshDatabase migrates only once per process. */
    protected array $exceptTables = ['permissions', 'role_permissions', 'tax_categories'];

    /** Real Mondays in the near future: worker processes use the real clock, so dates must be valid today. */
    private string $mon;
    private string $mon2;
    private string $mon3;

    protected function setUp(): void
    {
        parent::setUp();
        $base = \App\Services\Appointments\ClinicTime::today()->next(\Carbon\CarbonInterface::MONDAY)->addWeek();
        [$this->mon, $this->mon2, $this->mon3] = [$base->toDateString(), $base->addWeek()->toDateString(), $base->addWeeks(2)->toDateString()];
    }

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();   // leave the shared test database clean for other tests
        parent::tearDown();
    }

    /** @param list<array> $jobs @return list<array> results in job order */
    private function runWorkers(array $jobs, float $startInSeconds = 6.0, int $pauseMs = 200): array
    {
        $db = config('database.connections.mysql');
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => config('app.key'),
            'DB_CONNECTION' => 'mysql', 'DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'], 'DB_DATABASE' => $db['database'],
            'DB_USERNAME' => $db['username'], 'DB_PASSWORD' => (string) $db['password'],
            'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'LOG_CHANNEL' => 'stderr',
            'LOG_LEVEL' => 'critical',
        ]);
        $startAt = microtime(true) + $startInSeconds;
        $procs = [];
        foreach ($jobs as $i => $job) {
            $job += ['start_at' => $startAt, 'pause_ms' => $pauseMs];
            $cmd = [PHP_BINARY, base_path('tests/Support/concurrent_worker.php'), base64_encode(json_encode($job))];
            $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($p, 'could not start worker');
            $procs[$i] = [$p, $pipes];
        }
        $results = [];
        foreach ($procs as $i => [$p, $pipes]) {
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($p);
            $decoded = json_decode($stdout, true);
            $this->assertIsArray($decoded, "worker $i produced no JSON. stdout=[$stdout] stderr=[".substr($stderr, 0, 500).']');
            $results[$i] = $decoded;
        }

        return $results;
    }

    private function noFatal(array $results): void
    {
        foreach ($results as $i => $r) {
            $this->assertArrayNotHasKey('fatal', $r, "worker $i crashed: ".json_encode($r));
        }
    }

    /** No two appointments of a doctor that still hold a slot may overlap (existing_start < end AND existing_end > start). */
    private function assertNoOverlapForDoctor(int $doctorId): void
    {
        $rows = Appointment::query()->where('doctor_id', $doctorId)->holdingSlot()->get(['id', 'appointment_date', 'appointment_time', 'end_time']);
        foreach ($rows as $a) {
            $this->assertNotNull($a->end_time, "appointment {$a->id} has no end_time");
        }
        foreach ($rows as $x) {
            foreach ($rows as $y) {
                if ($x->id >= $y->id || $x->appointment_date->toDateString() !== $y->appointment_date->toDateString()) {
                    continue;
                }
                $overlap = $x->appointment_time < $y->end_time && $x->end_time > $y->appointment_time;
                $this->assertFalse($overlap, "OVERLAP: #{$x->id} {$x->appointment_time}-{$x->end_time} vs #{$y->id} {$y->appointment_time}-{$y->end_time}");
            }
        }
    }

    private function requestFor($patient, $doctor, $clinic, string $time, ?string $date = null): AppointmentRequest
    {
        Fixtures::livesWhereClinicIs($patient, $clinic);   // patients may only request clinics of their own city
        return app(BookingService::class)->createRequest($patient, $patient->user, [
            'doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'requested_date' => $date ?? $this->mon, 'requested_time' => $time,
        ]);
    }

    private function approveJob($rec, AppointmentRequest $r): array
    {
        return ['op' => 'approve', 'request_id' => $r->id, 'actor_user_id' => $rec->user_id, 'receptionist_id' => $rec->id];
    }

    // ----------------------------------------------------------------------------------------

    public function test_eight_processes_requesting_the_identical_slot_produce_exactly_one_appointment(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $jobs = [];
        for ($i = 0; $i < 8; $i++) {
            $jobs[] = $this->approveJob($rec, $this->requestFor(Fixtures::patient(), $doctor, $clinic, '10:00'));
        }

        $results = $this->runWorkers($jobs);

        $this->noFatal($results);
        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']), 'exactly one worker may win: '.json_encode($results));
        foreach (array_filter($results, fn ($r) => ! $r['ok']) as $r) {
            $this->assertSame(409, $r['status']);
        }
        $this->assertSame(1, Appointment::where('doctor_id', $doctor->id)->holdingSlot()->count());
        $this->assertSame(1, AppointmentRequest::where('status', 'APPROVED')->count());
        $this->assertSame(7, AppointmentRequest::where('status', 'PENDING')->count(), 'losers stay pending for the receptionist');
    }

    public function test_the_same_request_approved_three_times_at_once_creates_one_appointment(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $r = $this->requestFor($patient, $doctor, $clinic, '09:30');

        $results = $this->runWorkers([$this->approveJob($rec, $r), $this->approveJob($rec, $r), $this->approveJob($rec, $r)]);

        $this->noFatal($results);
        $this->assertCount(1, array_filter($results, fn ($x) => $x['ok']));
        $this->assertSame(1, Appointment::count());
    }

    public function test_partially_overlapping_slots_from_overlapping_windows_never_double_book(): void
    {
        // Two overlapping weekly windows produce two different slot grids (:00/:15/:30/:45 and :10/:25/:40/:55).
        // Starts such as 10:00 and 10:10 are BOTH valid slots yet overlap each other - the case a
        // UNIQUE(doctor,date,start) constraint cannot catch.
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        Fixtures::duration($doctor, 15);
        Fixtures::window($doctor, $clinic, 0, '09:00:00', '12:00:00');
        Fixtures::window($doctor, $clinic, 0, '09:10:00', '12:00:00');
        $rec = Fixtures::receptionist($clinic);
        $jobs = [];
        foreach (['10:00', '10:10', '10:15', '10:25', '10:30', '10:40', '10:45', '10:55'] as $t) {
            $jobs[] = $this->approveJob($rec, $this->requestFor(Fixtures::patient(), $doctor, $clinic, $t));
        }

        $results = $this->runWorkers($jobs);

        $this->noFatal($results);
        $wins = count(array_filter($results, fn ($r) => $r['ok']));
        $this->assertGreaterThanOrEqual(1, $wins);
        $this->assertLessThan(8, $wins, 'overlapping starts cannot all succeed');
        $this->assertNoOverlapForDoctor($doctor->id);
        $this->assertSame($wins, Appointment::where('doctor_id', $doctor->id)->holdingSlot()->count());
    }

    public function test_three_reschedules_into_the_same_target_slot_let_exactly_one_through(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $svc = app(BookingService::class);
        $a = $svc->approveRequest($this->requestFor(Fixtures::patient(), $doctor, $clinic, '09:00'), $rec->user, $rec->id);
        $b = $svc->approveRequest($this->requestFor(Fixtures::patient(), $doctor, $clinic, '09:15'), $rec->user, $rec->id);
        $c = $svc->approveRequest($this->requestFor(Fixtures::patient(), $doctor, $clinic, '09:30'), $rec->user, $rec->id);

        $results = $this->runWorkers(array_map(fn ($x) => ['op' => 'reschedule', 'appointment_id' => $x->id, 'date' => $this->mon, 'time' => '11:00', 'actor_user_id' => $rec->user_id], [$a, $b, $c]));

        $this->noFatal($results);
        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']));
        $this->assertSame(1, Appointment::where('appointment_time', '11:00:00')->count());
        $this->assertSame(3, Appointment::where('doctor_id', $doctor->id)->holdingSlot()->count(), 'nobody was lost or duplicated');
        $this->assertNoOverlapForDoctor($doctor->id);
    }

    public function test_a_reschedule_racing_a_new_booking_for_the_same_slot_has_one_winner(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $svc = app(BookingService::class);
        $a = $svc->approveRequest($this->requestFor(Fixtures::patient(), $doctor, $clinic, '09:00'), $rec->user, $rec->id);
        $pending = $this->requestFor(Fixtures::patient(), $doctor, $clinic, '10:30');

        $results = $this->runWorkers([
            ['op' => 'reschedule', 'appointment_id' => $a->id, 'date' => $this->mon, 'time' => '10:30', 'actor_user_id' => $rec->user_id],
            $this->approveJob($rec, $pending),
        ]);

        $this->noFatal($results);
        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']));
        $this->assertSame(1, Appointment::where('appointment_time', '10:30:00')->holdingSlot()->count());
        $this->assertNoOverlapForDoctor($doctor->id);
    }

    public function test_crossing_reschedules_between_two_days_do_not_deadlock(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();           // Monday window; both dates are Mondays
        $rec = Fixtures::receptionist($clinic);
        $svc = app(BookingService::class);
        $a = $svc->approveRequest($this->requestFor(Fixtures::patient(), $doctor, $clinic, '09:00', $this->mon), $rec->user, $rec->id);
        $b = $svc->approveRequest($this->requestFor(Fixtures::patient(), $doctor, $clinic, '09:00', $this->mon2), $rec->user, $rec->id);
        $jobs = [
            ['op' => 'reschedule', 'appointment_id' => $a->id, 'date' => $this->mon2, 'time' => '10:00', 'actor_user_id' => $rec->user_id],
            ['op' => 'reschedule', 'appointment_id' => $b->id, 'date' => $this->mon, 'time' => '10:00', 'actor_user_id' => $rec->user_id],
        ];

        $results = $this->runWorkers($jobs);

        $this->noFatal($results);                            // a deadlock would surface as a fatal QueryException
        $this->assertCount(2, array_filter($results, fn ($r) => $r['ok']), json_encode($results));
        $this->assertSame($this->mon2, $a->refresh()->appointment_date->toDateString());
        $this->assertSame($this->mon, $b->refresh()->appointment_date->toDateString());
    }

    public function test_cancel_racing_new_bookings_never_leaves_two_active_appointments_in_the_slot(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $svc = app(BookingService::class);
        $held = $svc->approveRequest($this->requestFor(Fixtures::patient(), $doctor, $clinic, '10:00'), $rec->user, $rec->id);
        $reqs = [];
        $svc->cancel($held, $rec->user);                      // free 10:00 so 4 valid requests for it can be created
        for ($i = 0; $i < 4; $i++) {
            $reqs[] = $this->requestFor(Fixtures::patient(), $doctor, $clinic, '10:00');
        }
        // put an appointment back at 10:00 (it will be cancelled concurrently with the 4 approvals)
        $again = $svc->approveRequest($this->requestFor(Fixtures::patient(), $doctor, $clinic, '10:00'), $rec->user, $rec->id);

        $jobs = [['op' => 'cancel', 'appointment_id' => $again->id, 'actor_user_id' => $rec->user_id]];
        foreach ($reqs as $r) {
            $jobs[] = $this->approveJob($rec, $r);
        }
        $results = $this->runWorkers($jobs);

        $this->noFatal($results);
        $this->assertTrue($results[0]['ok'], 'the cancel itself must succeed');
        $this->assertLessThanOrEqual(1, Appointment::where('appointment_time', '10:00:00')->holdingSlot()->count(), 'never two active appointments in one slot');
        $this->assertNoOverlapForDoctor($doctor->id);
    }

    public function test_five_waitlist_claims_for_one_free_slot_book_exactly_one(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        $entries = [];
        for ($i = 0; $i < 5; $i++) {
            $p = Fixtures::patient();
            $e = new AppointmentWaitlistEntry([
                'patient_id' => $p->id, 'doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'preferred_date' => $this->mon,
                'preferred_time_start' => '10:00:00', 'preferred_time_end' => '10:00:00', 'reason' => 'x',
            ]);
            $e->forceFill(['status' => 'NOTIFIED'])->save();
            $entries[] = [$e, $p];
        }

        $results = $this->runWorkers(array_map(fn ($ep) => ['op' => 'claim', 'entry_id' => $ep[0]->id, 'actor_user_id' => $ep[1]->user_id], $entries));

        $this->noFatal($results);
        $booked = array_filter($results, fn ($r) => $r['ok'] && ! ($r['taken'] ?? false));
        $this->assertCount(1, $booked, json_encode($results));
        $this->assertSame(1, Appointment::where('doctor_id', $doctor->id)->holdingSlot()->count());
        $this->assertSame(1, AppointmentWaitlistEntry::where('status', 'BOOKED')->count());
        $this->assertSame(4, AppointmentWaitlistEntry::where('status', 'WAITING')->count(), 'the others return to WAITING');
    }

    public function test_repeated_rounds_stay_consistent(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        foreach ([0, 1, 2] as $round) {
            $date = [$this->mon, $this->mon2, $this->mon3][$round];
            $jobs = [];
            foreach (['09:00', '09:15', '09:30'] as $t) {
                foreach ([1, 2, 3] as $dup) {                       // 3 competing requests per slot
                    $jobs[] = $this->approveJob($rec, $this->requestFor(Fixtures::patient(), $doctor, $clinic, $t, $date));
                }
            }
            $results = $this->runWorkers($jobs, 8.0, 50);
            $this->noFatal($results);
            $this->assertCount(3, array_filter($results, fn ($r) => $r['ok']), "round $round: one winner per slot");
        }
        $this->assertSame(9, Appointment::where('doctor_id', $doctor->id)->holdingSlot()->count());
        $this->assertNoOverlapForDoctor($doctor->id);
    }
}
