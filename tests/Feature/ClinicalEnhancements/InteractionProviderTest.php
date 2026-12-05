<?php

namespace Tests\Feature\ClinicalEnhancements;

use App\Services\Clinical\Interactions\ExternalHttpProvider;
use App\Services\Clinical\Interactions\InteractionAdapter;
use App\Services\Clinical\Interactions\InteractionChecker;
use App\Services\Clinical\Interactions\InteractionProvider;
use App\Services\Clinical\Interactions\InteractionReport;
use App\Services\Clinical\Interactions\LocalCatalogueProvider;
use App\Services\Clinical\Interactions\ProviderUnavailableException;
use App\Services\Clinical\Interactions\UnconfiguredProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Support\ActsAsRoles;
use Tests\Support\ClinicalFixtures;
use Tests\TestCase;

/**
 * Feature 6 — the provider-independent LAYER only. FICTIONAL TestAdapter data below exists solely inside this test file to prove
 * error handling; it is not a drug database and nothing in the application ships vendor data. Status: Blocked / Awaiting Licensed Provider.
 */
class InteractionProviderTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function rx(): array
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();

        return [$clinic, $doctor, $appt, ClinicalFixtures::draft($appt, $doctor, ['Fictoin', 'Fictoral'])];
    }

    public function test_default_provider_is_still_the_local_demonstration_catalogue(): void
    {
        config(['clinicconnect.clinical.interaction_provider' => 'local']);
        $this->assertInstanceOf(LocalCatalogueProvider::class, app(InteractionProvider::class));
    }

    public function test_none_means_every_check_is_unavailable_never_clear_and_the_ui_says_blocked(): void
    {
        config(['clinicconnect.clinical.interaction_provider' => 'none']);
        [$clinic, $doctor, $appt, $rx] = $this->rx();
        $report = app(InteractionChecker::class)->check($rx);
        $this->assertSame(InteractionReport::UNAVAILABLE, $report->status);
        $this->assertSame('unconfigured', $report->provider);
        $this->assertStringContainsString('Awaiting Licensed Provider', (string) $report->error);
        $this->assertTrue($report->requiresAcknowledgement());
        $this->assertSame([], $report->interactions);
        $this->assertSame(['Fictoin', 'Fictoral'], $report->unchecked);
        $html = $this->asDoctor($doctor, $clinic)->get(route('doctor.consultation.show', $appt))->assertOk()->getContent();
        $this->assertStringContainsString('data-testid="ix-blocked-notice"', $html);
        $this->assertStringNotContainsString('data-testid="ix-demo-notice"', $html);       // it is not "demonstration data" either
        $this->assertStringNotContainsString('No interactions found', $html);
    }

    public function test_finalizing_with_no_provider_requires_the_clinicians_explicit_reasoned_acknowledgement(): void
    {
        config(['clinicconnect.clinical.interaction_provider' => 'none']);
        [$clinic, $doctor, , $rx] = $this->rx();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.finalize', $rx))->assertSessionHas('error');
        $this->assertSame('draft', $rx->refresh()->status);
    }

    public function test_external_without_an_approved_adapter_or_credentials_degrades_to_the_safe_unavailable_provider(): void
    {
        config(['clinicconnect.clinical.interaction_provider' => 'external', 'clinicconnect.clinical.external_provider' => ['adapter' => '', 'base_url' => '', 'api_key' => '']]);
        $this->assertInstanceOf(UnconfiguredProvider::class, app(InteractionProvider::class));
        config(['clinicconnect.clinical.external_provider' => ['adapter' => \stdClass::class, 'base_url' => 'https://x.test', 'api_key' => 'k']]);
        $this->assertInstanceOf(UnconfiguredProvider::class, app(InteractionProvider::class));           // not an InteractionAdapter
        config(['clinicconnect.clinical.external_provider' => ['adapter' => TestAdapter::class, 'base_url' => '', 'api_key' => 'k']]);
        $this->assertInstanceOf(UnconfiguredProvider::class, app(InteractionProvider::class));
        config(['clinicconnect.clinical.interaction_provider' => 'bogus']);
        $this->expectException(\RuntimeException::class);
        app(InteractionProvider::class);
    }

    public function test_a_configured_adapter_returns_results_and_the_dataset_version_is_recorded_in_the_report(): void
    {
        config(['clinicconnect.clinical.interaction_provider' => 'external', 'clinicconnect.clinical.external_provider' => ['adapter' => TestAdapter::class, 'base_url' => 'https://api.example.test', 'api_key' => 'SECRET-KEY-123', 'timeout' => 2]]);
        Http::fake(['api.example.test/*' => Http::response(['version' => '2026.04-test', 'pairs' => [['a' => 'Fictoin', 'b' => 'Fictoral', 'sev' => 'moderate', 'text' => 'Fictional test text.']]], 200)]);
        [, , , $rx] = $this->rx();
        $report = app(InteractionChecker::class)->check($rx);
        $this->assertSame(InteractionReport::WARNINGS, $report->status);
        $this->assertSame('2026.04-test', $report->datasetVersion);
        $this->assertSame('testvendor-v1', $report->provider);
        $this->assertSame('2026.04-test', $report->toArray()['dataset_version']);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer SECRET-KEY-123') && ! str_contains($r->body(), 'patient'));      // key only in the header; no patient data sent
    }

    public function test_timeouts_server_errors_and_garbage_fail_closed_and_never_log_secrets_or_clinical_data(): void
    {
        config(['clinicconnect.clinical.interaction_provider' => 'external', 'clinicconnect.clinical.external_provider' => ['adapter' => TestAdapter::class, 'base_url' => 'https://api.example.test', 'api_key' => 'SECRET-KEY-123', 'timeout' => 1]]);
        Log::spy();
        [, , , $rx] = $this->rx();
        foreach ([
            fn () => Http::fake(['*' => fn () => throw new ConnectionException('cURL error 28: timed out')]),
            fn () => Http::fake(['*' => Http::response('boom', 503)]),
            fn () => Http::fake(['*' => Http::response('not json at all', 200)]),
            fn () => Http::fake(['*' => Http::response(['unexpected' => true], 200)]),
        ] as $arrange) {
            $arrange();
            $r = app(InteractionChecker::class)->check($rx);
            $this->assertSame(InteractionReport::UNAVAILABLE, $r->status);
            $this->assertSame([], $r->interactions);
            $this->assertTrue($r->requiresAcknowledgement());
        }
        Log::shouldHaveReceived('error')->atLeast()->times(4)->withArgs(function ($msg, $ctx = []) {
            $flat = $msg.json_encode($ctx);

            return ! str_contains($flat, 'SECRET-KEY-123') && ! str_contains($flat, 'Fictoin');
        });
    }

    public function test_the_wrapper_refuses_to_call_out_without_credentials(): void
    {
        $p = new ExternalHttpProvider(new TestAdapter, 'https://api.example.test', '', 2);
        Http::fake();
        $this->expectException(ProviderUnavailableException::class);
        try {
            $p->find([['name' => 'x', 'medicine_id' => null]]);
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_no_vendor_adapter_or_interaction_data_ships_in_the_application(): void
    {
        $dir = base_path('app/Services/Clinical/Interactions');
        $this->assertSame([], array_values(array_filter(glob($dir.'/*Adapter.php'), fn ($f) => basename($f) !== 'InteractionAdapter.php')));
        $this->assertSame('', (string) config('clinicconnect.clinical.external_provider.api_key'));
    }
}

/** FICTIONAL wire format used only by these tests. */
class TestAdapter implements InteractionAdapter
{
    public function key(): string
    {
        return 'testvendor-v1';
    }

    public function label(): string
    {
        return 'Test vendor (fictional, tests only)';
    }

    public function prepare(PendingRequest $http, string $apiKey): PendingRequest
    {
        return $http->withToken($apiKey);
    }

    public function buildRequest(array $drugs): array
    {
        return ['method' => 'POST', 'path' => 'v1/check', 'body' => ['drugs' => array_column($drugs, 'name')]];
    }

    public function parse(Response $response, array $drugs): array
    {
        $j = $response->json();
        if (! is_array($j) || ! isset($j['pairs'])) {
            throw new \UnexpectedValueException('bad payload');
        }

        return ['interactions' => array_map(fn ($p) => ['a' => $p['a'], 'b' => $p['b'], 'severity' => $p['sev'], 'description' => $p['text'], 'source' => 'testvendor'], $j['pairs']), 'unresolved' => [], 'dataset_version' => $j['version'] ?? null];
    }
}
