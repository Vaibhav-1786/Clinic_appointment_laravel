<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers + a nonce-based Content-Security-Policy.
 * The CSP allows Google Identity Services (Google Sign-In) and nothing else external.
 * It is not sent while the Vite dev server is running (hot file present), because HMR needs
 * additional origins; production builds always get the full policy.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(Str::random(24));
        Vite::useCspNonce($nonce);
        view()->share('cspNonce', $nonce);

        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(self), microphone=(self), geolocation=(self)');
        // Milestone 11: nothing for a signed-in user may be stored by browsers, proxies or the service worker.
        if ($request->hasSession() && $request->user()) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('Pragma', 'no-cache');
        }
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (! file_exists(public_path('hot'))) {
            $csp = implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}' https://accounts.google.com/gsi/client",
                "style-src 'self' 'unsafe-inline' https://accounts.google.com/gsi/style",
                "img-src 'self' data: blob:",
                "font-src 'self' data:",
                "connect-src 'self' https://accounts.google.com/gsi/",
                "frame-src https://accounts.google.com/gsi/",
                "media-src 'self' blob:",
                "worker-src 'self'",
                "manifest-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'none'",
            ]);
            $response->headers->set('Content-Security-Policy', $csp);
        }

        return $response;
    }
}
