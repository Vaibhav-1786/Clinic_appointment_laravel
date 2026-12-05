<?php

namespace Tests\Feature\Integrations;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Milestone 11 PWA: static manifest/worker/offline page checks and the no-store rule for signed-in responses. */
class PwaTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    public function test_manifest_is_valid_and_its_icons_exist_with_the_declared_sizes(): void
    {
        $m = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, 512, JSON_THROW_ON_ERROR);
        foreach (['name', 'short_name', 'start_url', 'scope', 'display', 'theme_color', 'background_color', 'icons'] as $k) {
            $this->assertArrayHasKey($k, $m);
        }
        $this->assertSame('standalone', $m['display']);
        $this->assertSame('/', $m['scope']);
        $this->assertSame('/', $m['start_url']);
        $purposes = [];
        foreach ($m['icons'] as $i) {
            $f = public_path(ltrim($i['src'], '/'));
            $this->assertFileExists($f);
            [$w, $h] = getimagesize($f);
            $this->assertSame($i['sizes'], "{$w}x{$h}");
            $purposes[] = $i['purpose'];
        }
        $this->assertContains('maskable', $purposes);
        $this->assertTrue(collect($m['icons'])->contains(fn ($i) => $i['sizes'] === '512x512'));
        $this->assertTrue(collect($m['icons'])->contains(fn ($i) => $i['sizes'] === '192x192'));
    }

    public function test_layout_links_manifest_and_offline_strings_in_all_locales(): void
    {
        $this->get('/')->assertOk()->assertSee('rel="manifest"', false)->assertSee('theme-color', false)->assertSee('id="cc-pwa"', false);
        $en = require base_path('lang/en/pwa.php');
        foreach (['hi', 'gu'] as $l) {
            $tr = require base_path("lang/$l/pwa.php");
            $this->assertSame(array_keys($en), array_keys($tr));
            $this->assertNotSame($en['offline'], $tr['offline']);
        }
    }

    public function test_service_worker_policy_is_static_only(): void
    {
        $sw = file_get_contents(public_path('sw.js'));
        $code = preg_replace(['#/\*.*?\*/#s', '#^\s*//.*$#m'], '', $sw);   // judge the code, not the comments
        foreach (['SyncManager', 'periodicSync', 'indexedDB', 'localStorage', 'pages'] as $bad) {
            $this->assertStringNotContainsString($bad, $code);
        }
        $this->assertDoesNotMatchRegularExpression('/\\bsync\\b|addEventListener\\(.sync./i', $code);
        $this->assertStringContainsString('(build\/assets|icons)', $code);
        $this->assertStringContainsString("OFFLINE_URL = '/offline.html'", $code);
        // skipWaiting only on the explicit, user-approved message
        $this->assertSame(1, substr_count($code, 'skipWaiting()'));
        $this->assertStringContainsString("event.data === 'SKIP_WAITING'", $code);
        // navigations are answered from the network; the response is never put in a cache
        $this->assertDoesNotMatchRegularExpression('/isNavigation[^}]*cache\.put/s', $code);
    }

    public function test_offline_page_is_static_generic_and_contains_no_personal_or_script_dependencies(): void
    {
        $h = file_get_contents(public_path('offline.html'));
        $this->assertStringContainsString('lang="hi"', $h);
        $this->assertStringContainsString('lang="gu"', $h);
        $this->assertDoesNotMatchRegularExpression('/csrf|_token|<script[^>]+src=|<link[^>]+href=["\']http|<img/i', $h);
        $this->assertStringContainsString('never saved on this device', $h);
    }

    public function test_signed_in_responses_are_no_store_and_public_pages_are_unchanged(): void
    {
        $p = Fixtures::patient();
        $r = $this->asPatient($p)->get(route('patient.dashboard'))->assertOk();
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $r->headers->get('Cache-Control'));
        $this->freshRequest(true);
        $pub = $this->get('/')->assertOk();
        $this->assertStringNotContainsString('no-store', (string) $pub->headers->get('Cache-Control'));
    }

    public function test_csp_allows_the_worker_and_manifest_from_self_only(): void
    {
        $csp = $this->get('/')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("worker-src 'self'", $csp);
        $this->assertStringContainsString("manifest-src 'self'", $csp);
    }

    public function test_browser_script_stores_nothing_and_clears_the_static_cache_on_logout(): void
    {
        $js = file_get_contents(base_path('resources/js/pwa.js'));
        foreach (['localStorage', 'sessionStorage', 'indexedDB', 'caches.open', 'sync.register'] as $bad) {
            $this->assertStringNotContainsString($bad, $js);
        }
        $this->assertStringContainsString("postMessage('CLEAR_STATIC')", $js);
        $this->assertStringContainsString("'SKIP_WAITING'", $js);
    }
}
