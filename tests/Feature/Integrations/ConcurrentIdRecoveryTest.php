<?php

namespace Tests\Feature\Integrations;

use App\Mail\IdRecoveryMail;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Real multi-process race on the single-use token. Group: concurrency. */
#[\PHPUnit\Framework\Attributes\Group('concurrency')]
class ConcurrentIdRecoveryTest extends TestCase
{
    use DatabaseTruncation;

    protected array $exceptTables = ['permissions', 'role_permissions', 'tax_categories'];

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    public function test_five_simultaneous_uses_of_one_link_reveal_the_id_exactly_once(): void
    {
        Mail::fake();
        $doc = Fixtures::doctor(Fixtures::clinic());
        $this->post(route('recovery.send', 'doctor'), ['email' => $doc->user->email]);
        $url = null;
        Mail::assertSent(IdRecoveryMail::class, function ($m) use (&$url) { $url = $m->url; return true; });
        $token = basename(parse_url($url, PHP_URL_PATH));

        $db = config('database.connections.mysql');
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'mysql', 'DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'],
            'DB_DATABASE' => $db['database'], 'DB_USERNAME' => $db['username'], 'DB_PASSWORD' => (string) $db['password'], 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'LOG_CHANNEL' => 'stderr', 'LOG_LEVEL' => 'critical',
        ]);
        $startAt = microtime(true) + 5.0;
        $procs = [];
        for ($i = 0; $i < 5; $i++) {
            $job = ['op' => 'consume', 'token' => $token, 'start_at' => $startAt];
            $p = proc_open([PHP_BINARY, base_path('tests/Support/m11_worker.php'), base64_encode(json_encode($job))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($p);
            $procs[] = [$p, $pipes];
        }
        $revealed = 0;
        foreach ($procs as $i => [$p, $pipes]) {
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($p);
            $d = json_decode($stdout, true);
            $this->assertIsArray($d, "worker $i: no JSON. stdout=[$stdout] stderr=[".substr($stderr, 0, 400).']');
            $this->assertArrayNotHasKey('error', $d, json_encode($d));
            $this->assertArrayNotHasKey('fatal', $d, json_encode($d));
            if ($d['revealed']) {
                $revealed++;
                $this->assertSame([$doc->doctor_code], $d['values']);
            }
        }
        $this->assertSame(1, $revealed, 'a single-use link must reveal the ID exactly once under parallel use');
    }
}
