<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureClinicWorkflow;
use App\Http\Middleware\EnsureSessionMatchesRole;
use App\Http\Middleware\RoleAwareStartSession;
use App\Http\Middleware\ScopeRoleContext;
use App\Support\RoleContext;
use Illuminate\Session\Middleware\StartSession;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
            'account.active' => EnsureAccountActive::class,
            'clinic.workflow' => EnsureClinicWorkflow::class,
            'auth.session' => AuthenticateSession::class,
            'patient.city' => \App\Http\Middleware\RequirePatientCity::class,
        ]);
        // Workflow gate runs before implicit route-model binding, so a doctor of a receptionist clinic gets a uniform 403 (never a 404 that hints at record existence).
        $middleware->prependToPriorityList(before: \Illuminate\Routing\Middleware\SubstituteBindings::class, prepend: EnsureClinicWorkflow::class);
        // Independent per-role sessions in one browser: the role context is resolved from the URL before routing,
        // then selects which session cookie the (otherwise stock) session middleware reads and writes.
        $middleware->prepend(ScopeRoleContext::class);
        $middleware->replaceInGroup('web', StartSession::class, RoleAwareStartSession::class);
        $middleware->web(append: [EnsureSessionMatchesRole::class, SetLocale::class, SecurityHeaders::class]);
        // First-time patient Terms & Privacy consent gate. Last in the group so its own redirects still get the security headers; a no-op for everyone but a patient who owes consent.
        $middleware->web(append: [\App\Http\Middleware\EnsurePatientTermsAccepted::class]);
        $middleware->redirectGuestsTo(fn (Request $request) => RoleContext::loginUrl($request));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->expectsJson(),
        );
    })->create();
