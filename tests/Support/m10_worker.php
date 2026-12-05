<?php

/**
 * Worker process for Milestone 10 concurrency tests: ONE operation per PHP process, its own DB connection, released by a shared start barrier.
 * Test-only: refuses to run unless the database name ends in "_test".
 */

use App\Models\PatientConsent;
use App\Models\SecondOpinionRequest;
use App\Models\SosAlert;
use App\Models\User;
use App\Services\PatientExtras\ConsentService;
use App\Services\PatientExtras\PatientExtrasNotifier;
use App\Services\PatientExtras\SecondOpinionService;
use App\Services\PatientExtras\SosService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

$job = json_decode(base64_decode($argv[1] ?? ''), true);
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = (string) config('database.connections.mysql.database');
if (! str_ends_with($db, '_test') || $app->environment() !== 'testing') {
    fwrite(STDOUT, json_encode(['ok' => false, 'fatal' => "refusing to run against [$db]"]));
    exit(2);
}

$pauseUs = (int) ($job['pause_ms'] ?? 200) * 1000;
// Widen the race window INSIDE the transaction: without correct locking these make duplicates/violations near-certain.
PatientConsent::updating(function () use ($pauseUs) { usleep($pauseUs); });
SecondOpinionRequest::creating(function () use ($pauseUs) { usleep($pauseUs); });
SosAlert::creating(function () use ($pauseUs) { usleep($pauseUs); });
\App\Models\NotificationDelivery::creating(function () use ($pauseUs) { usleep($pauseUs); });

while (microtime(true) < $job['start_at'] + ($job['delay_ms'] ?? 0) / 1000) {
    usleep(500);
}

$out = ['op' => $job['op'], 'ok' => false];
try {
    switch ($job['op']) {
        case 'withdraw':
            $app->make(ConsentService::class)->withdraw(PatientConsent::findOrFail($job['consent_id']), User::findOrFail($job['user_id']), 'concurrent test');
            $out['ok'] = true;
            break;
        case 'access':
            $viewer = User::findOrFail($job['user_id']);
            try {
                $app->make(ConsentService::class)->readUnder($job['consent_id'], $viewer, 'prescription', function () use ($pauseUs) { usleep($pauseUs * 3); return 'data'; }, 'concurrent');
                $out['allowed'] = true;
            } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $out['allowed'] = false;
            }
            $out['ok'] = true;
            break;
        case 'submit_second_opinion':
            try {
                $r = $app->make(SecondOpinionService::class)->submit(App\Models\Patient::findOrFail($job['patient_id']), User::findOrFail($job['user_id']), $job['payload']);
                $out['created'] = true;
                $out['request_id'] = $r->id;
            } catch (ValidationException $e) {
                $out['created'] = false;
            }
            $out['ok'] = true;
            break;
        case 'sos':
            $p = App\Models\Patient::findOrFail($job['patient_id']);
            $r = $app->make(SosService::class)->create($p, User::findOrFail($job['user_id']), 'concurrent');
            $out['created'] = $r['created'];
            $out['ok'] = true;
            break;
        case 'deliver':
            $r = $app->make(PatientExtrasNotifier::class)->to((int) $job['user_id'], null, 'reminder', 'extras_notice', 'Concurrent delivery', ['x'], 'normal', ['extras_notice', 1], ['extras_notice', 424242], ['in_app']);
            $out['in_app'] = $r['in_app'];
            $out['ok'] = true;
            break;
        default:
            $out['fatal'] = 'unknown op';
    }
} catch (Throwable $e) {
    $out['error'] = get_class($e).': '.substr($e->getMessage(), 0, 300);
}
fwrite(STDOUT, json_encode($out));
