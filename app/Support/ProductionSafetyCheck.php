<?php

namespace App\Support;

use RuntimeException;

/**
 * Fails loud (instead of silently shipping an insecure configuration) when the application
 * boots with APP_ENV=production but debug output or an insecure session cookie would still be
 * active. This does not change any existing behaviour outside production: in local/testing/
 * staging environments this check is a no-op, exactly like ClinicalReferenceDemoSeeder's
 * production guard is a no-op outside production.
 *
 * This exists because the operator checklist already documents that
 * APP_DEBUG and SESSION_SECURE_COOKIE must be set correctly for production, but nothing
 * previously enforced that at runtime — a misconfigured .env would silently ship stack traces
 * or a non-secure session cookie. This class only detects and reports the misconfiguration; it
 * does not change the default values in .env.example, which remain the documented local-dev
 * template.
 */
class ProductionSafetyCheck
{
    /**
     * @throws RuntimeException if running in production with an unsafe configuration.
     */
    public static function assert(string $environment, bool $debug, ?bool $secureSessionCookie): void
    {
        if ($environment !== 'production') {
            return;
        }

        $violations = [];

        if ($debug) {
            $violations[] = 'APP_DEBUG is true in production (stack traces and environment details would be exposed to users).';
        }

        if ($secureSessionCookie !== true) {
            $violations[] = 'SESSION_SECURE_COOKIE is not explicitly true in production (the session cookie could be sent over plain HTTP).';
        }

        if ($violations !== []) {
            throw new RuntimeException(
                "Refusing to boot in production with an unsafe configuration:\n - ".implode("\n - ", $violations)
                .("\nSet APP_DEBUG=false and SESSION_SECURE_COOKIE=true in the server's .env.")
            );
        }
    }
}
