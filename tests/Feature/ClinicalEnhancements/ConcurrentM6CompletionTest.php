<?php

namespace Tests\Feature\ClinicalEnhancements;

use App\Models\AuditLog;
use App\Models\CareChecklistItem;
use App\Models\Medicine;
use App\Models\PatientVisibleNote;
use App\Models\User;
use App\Services\Clinical\CareChecklistService;
use App\Services\Clinical\PatientVisibleNoteService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\ClinicalFixtures;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Real multi-process races for the M6-completion features (same harness as ConcurrentClinicalTest). Group: concurrency. */
#[\PHPUnit\Framework\Attributes\Group('concurrency')]
class ConcurrentM6CompletionTest extends TestCase
{
    use DatabaseTruncation;

    protected array $exceptTables = ['permissions', 'role_permissions', 'tax_categories'];

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    private function runWorkers(array $jobs, float $startIn = 6.0, int $pauseMs = 250): array
    {
        $db = config('database.connections.mysql');
        $env = array_merge(getenv(), ['APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'mysql', 'DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'],
            'DB_DATABASE' => $db['database'], 'DB_USERNAME' => $db['username'], 'DB_PASSWORD' => (string) $db['password'], 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'LOG_CHANNEL' => 'stderr', 'LOG_LEVEL' => 'critical']);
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

    private function wins(array $r): int
    {
        return count(array_filter($r, fn ($x) => $x['ok'] ?? false));
    }

    public function test_four_simultaneous_identical_catalogue_entries_create_exactly_one_row(): void
    {
        $admin = Fixtures::user('admin');
        $r = $this->runWorkers(array_fill(0, 4, ['op' => 'med_create', 'name' => 'Racemol', 'actor_user_id' => $admin->id]));
        $this->assertSame(1, $this->wins($r), json_encode($r));
        $this->assertSame(1, Medicine::where('name', 'Racemol')->count());
        $this->assertSame(1, AuditLog::where('action', 'MEDICINE_CATALOGUE_CREATED')->count());
    }

    public function test_simultaneous_approvals_publish_once_and_the_version_is_not_double_counted(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $n = app(PatientVisibleNoteService::class)->saveDraft($appt, $doctor, $doctor->user, 'Title', 'Body');
        $r = $this->runWorkers(array_fill(0, 4, ['op' => 'pvn_publish', 'note_id' => $n->id, 'doctor_id' => $doctor->id, 'actor_user_id' => $doctor->user_id]));
        $this->assertSame(1, $this->wins($r), json_encode($r));
        $this->assertSame(1, $n->refresh()->published_version);
        $this->assertSame(1, AuditLog::where('action', 'PATIENT_NOTE_PUBLISHED')->count());
    }

    public function test_publish_racing_a_withdrawal_never_leaves_a_half_state(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $svc = app(PatientVisibleNoteService::class);
        $n = $svc->saveDraft($appt, $doctor, $doctor->user, 'Title', 'Body');
        $svc->publish($n, $doctor, $doctor->user, true);
        $base = ['note_id' => $n->id, 'doctor_id' => $doctor->id, 'actor_user_id' => $doctor->user_id];
        $r = $this->runWorkers([$base + ['op' => 'pvn_withdraw'], $base + ['op' => 'pvn_withdraw'], $base + ['op' => 'pvn_withdraw']]);
        $this->assertSame(1, $this->wins($r), json_encode($r));
        $n->refresh();
        $this->assertSame(PatientVisibleNote::WITHDRAWN, $n->status);
        $this->assertSame(1, \App\Models\PatientVisibleNoteEvent::where('event', 'withdrawn')->count());
    }

    public function test_simultaneous_completion_of_one_checklist_item_is_recorded_once(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $item = app(CareChecklistService::class)->add($appt, $doctor, $doctor->user, ['item_text' => 'Race item', 'category' => 'medication']);
        $r = $this->runWorkers(array_fill(0, 4, ['op' => 'chk_status', 'item_id' => $item->id, 'to' => 'completed', 'actor_user_id' => $doctor->user_id]));
        $this->assertSame(1, $this->wins($r), json_encode($r));
        $this->assertSame(2, $item->events()->count(), 'created + exactly one completion');
        $this->assertSame('completed', CareChecklistItem::findOrFail($item->id)->status);
    }
}
