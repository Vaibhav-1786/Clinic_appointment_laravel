<?php

/**
 * Worker process for Milestone 11 concurrency tests: ONE operation per PHP process, own DB connection, released by a shared start barrier.
 * Test-only: refuses to run unless the database name ends in "_test".
 */

use App\Services\Auth\IdRecoveryService;

require __DIR__.'/../../vendor/autoload.php';

$job = json_decode(base64_decode($argv[1] ?? ''), true);
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = (string) config('database.connections.mysql.database');
if (! str_ends_with($db, '_test') || $app->environment() !== 'testing') {
    fwrite(STDOUT, json_encode(['ok' => false, 'fatal' => "refusing to run against [$db]"]));
    exit(2);
}

while (microtime(true) < $job['start_at']) {
    usleep(500);
}

$out = ['op' => $job['op'], 'ok' => false];
try {
    switch ($job['op']) {
        case 'consume':
            $r = $app->make(IdRecoveryService::class)->consume($job['token']);
            $out['revealed'] = $r !== null;
            $out['values'] = $r['values'] ?? [];
            $out['ok'] = true;
            break;
        default:
            $out['fatal'] = 'unknown op';
    }
} catch (Throwable $e) {
    $out['error'] = get_class($e).': '.substr($e->getMessage(), 0, 300);
}
fwrite(STDOUT, json_encode($out));
