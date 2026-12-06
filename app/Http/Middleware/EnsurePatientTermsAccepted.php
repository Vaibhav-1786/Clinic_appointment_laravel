<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server-side gate for the first-time Terms of Service & Privacy Notice consent (patients only).
 *
 * Registered once on the `web` group (bootstrap/app.php) because patient pages live in several route files plus the shared
 * authenticated routes: a gate attached to route groups could silently miss one. It does nothing unless the request belongs to
 * an authenticated PATIENT whose consent is outstanding (User::requiresTermsConsent(), read from the database on every request),
 * so guests, doctors, receptionists, admins, existing patients and every public page behave exactly as before.
 *
 * An outstanding patient may only reach: the consent page and its accept endpoint, logout, and the language / theme switches
 * shown in the header. Everything else is redirected to the consent page (JSON callers get a 403 carrying the same target),
 * so closing the modal, refreshing, opening a new tab or typing a URL cannot bypass it. The allowed routes are never redirected,
 * so there is no redirect loop.
 */
class EnsurePatientTermsAccepted
{
    /** Route names an outstanding patient may still use. */
    private const ALLOWED = ['patient.terms.*', 'logout', 'locale.*', 'account.theme'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->requiresTermsConsent() || $request->routeIs(...self::ALLOWED)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('consent.required_message'), 'redirect' => route('patient.terms.show')], 403);
        }

        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());   // sent here by the server, never by the client; scoped + same-origin checked on accept
        }
        $request->session()->reflash();                                       // keep a pending flash message (e.g. the registration welcome) for the consent page

        return redirect()->route('patient.terms.show');
    }
}
