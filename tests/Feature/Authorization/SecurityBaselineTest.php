<?php

namespace Tests\Feature\Authorization;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\Support\Fixtures;
use Tests\TestCase;

class SecurityBaselineTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_state_changing_route_is_covered_by_csrf_protection(): void
    {
        $this->app->make(\Illuminate\Contracts\Http\Kernel::class);   // registers the middleware groups on the router
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            /** @var LaravelRoute $route */
            if (array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) === []) {
                continue;
            }
            if (in_array($route->uri(), ['up'], true)) {
                continue;
            }
            $middleware = app('router')->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware());
            $this->assertContains(PreventRequestForgery::class, $middleware, "POST route {$route->uri()} lacks CSRF protection");
            $checked++;
        }
        $this->assertGreaterThan(10, $checked);
        // and no URI is exempt
        $mw = app(PreventRequestForgery::class);
        $except = (new \ReflectionClass($mw))->hasProperty('except') ? (new \ReflectionProperty($mw, 'except'))->getValue($mw) : [];
        $this->assertSame([], $except, 'no CSRF exemptions are allowed');
    }

    public function test_csrf_middleware_rejects_a_post_without_a_token_when_enforced(): void
    {
        // Laravel skips CSRF checks while running unit tests; force enforcement to prove it works.
        $enforcing = new class(app(), app('encrypter')) extends PreventRequestForgery {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        };
        $request = Request::create('/login/patient', 'POST', ['email' => 'a@b.test']);
        $request->setLaravelSession(app('session.store'));

        $this->expectException(TokenMismatchException::class);
        $enforcing->handle($request, fn () => response('ok'));
    }

    public function test_csrf_middleware_accepts_a_matching_token(): void
    {
        $enforcing = new class(app(), app('encrypter')) extends PreventRequestForgery {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        };
        $store = app('session.store');
        $store->start();
        $request = Request::create('/login/patient', 'POST', ['_token' => $store->token()]);
        $request->setLaravelSession($store);

        $this->assertSame('ok', $enforcing->handle($request, fn () => response('ok'))->getContent());
    }

    public function test_security_headers_and_nonce_csp_are_sent(): void
    {
        $r = $this->get(route('login.show', 'patient'));

        $r->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $csp = $r->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringNotContainsString("'unsafe-inline'", explode('style-src', $csp)[0], 'scripts must not allow unsafe-inline');

        preg_match("/script-src [^;]*'nonce-([^']+)'/", $csp, $m);
        $this->assertNotEmpty($m[1] ?? null);
        $r->assertSee('nonce="'.$m[1].'"', false);   // the inline theme script carries the same nonce
    }

    public function test_the_nonce_changes_on_every_request(): void
    {
        $a = $this->get(route('home'))->headers->get('Content-Security-Policy');
        $b = $this->get(route('home'))->headers->get('Content-Security-Policy');
        $this->assertNotSame($a, $b);
    }

    public function test_session_cookie_is_http_only_and_same_site(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
        $this->assertSame(120, config('session.lifetime'));
    }

    public function test_user_content_is_html_escaped_in_pages(): void
    {
        $p = Fixtures::patient();
        $p->update(['full_name' => '<script>alert(1)</script>', 'allergies' => '"><img src=x onerror=alert(2)>']);

        $html = $this->actingAs($p->user)->get(route('patients.show', $p))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_sql_metacharacters_in_login_are_treated_as_data(): void
    {
        $this->post(route('login.patient'), ['email' => "' OR '1'='1' --", 'password' => "' OR '1'='1"])->assertSessionHasErrors(['email' => 'Invalid credentials']);
        $this->post(route('login.admin'), ['email' => "admin'; DROP TABLE users; --", 'password' => 'x'])->assertSessionHasErrors('email');
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('users'));
        $this->assertGuest();
    }

    public function test_layout_has_accessibility_and_theme_hooks(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('lang="en"', false)
            ->assertSee('class="skip-link"', false)
            ->assertSee('id="main-content"', false)
            ->assertSee('data-theme-choice="light"', false)
            ->assertSee('data-theme-choice="dark"', false)
            ->assertSee('data-theme-choice="auto"', false)
            ->assertSee("localStorage.getItem('cc-theme')", false)
            ->assertSee('name="csrf-token"', false);
    }

    public function test_forms_carry_a_csrf_field(): void
    {
        foreach (['login.show' => 'patient', 'register' => null, 'password.request' => null] as $route => $arg) {
            $this->get($arg ? route($route, $arg) : route($route))->assertSee('name="_token"', false);
        }
    }
}
