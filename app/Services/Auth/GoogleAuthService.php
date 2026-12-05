<?php

namespace App\Services\Auth;

use App\Exceptions\LoginException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Verifies a Google Identity Services ID token server-side. The browser only forwards the opaque
 * credential; it never tells us who the user is.
 *
 * Verification is delegated to Google's tokeninfo endpoint (Google checks signature and expiry),
 * then audience, issuer and email_verified are checked here. For very high volumes, verify the JWT
 * locally against Google's JWKS instead (documented in README).
 */
class GoogleAuthService
{
    private const ENDPOINT = 'https://oauth2.googleapis.com/tokeninfo';

    public function isConfigured(): bool
    {
        return (string) config('services.google.client_id') !== '';
    }

    /** @return array{google_id: string, email: string, full_name: string} */
    public function verify(?string $credential): array
    {
        if (! $credential) {
            throw new LoginException('Missing Google credential');
        }
        if (! $this->isConfigured()) {
            throw new LoginException('Google Sign-In is not configured on this server', 503);
        }

        try {
            $response = Http::timeout(8)->acceptJson()->get(self::ENDPOINT, ['id_token' => $credential]);
        } catch (Throwable) {
            throw new LoginException('Google Sign-In is temporarily unavailable', 503);
        }
        if (! $response->ok()) {
            throw new LoginException('Invalid or expired Google credential');
        }
        $c = $response->json();
        if (! is_array($c)) {
            throw new LoginException('Invalid or expired Google credential');
        }
        if (($c['aud'] ?? null) !== config('services.google.client_id')) {
            throw new LoginException('Invalid or expired Google credential');
        }
        if (! in_array($c['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)) {
            throw new LoginException('Invalid Google credential issuer');
        }
        if ((int) ($c['exp'] ?? 0) < time()) {
            throw new LoginException('Invalid or expired Google credential');
        }
        if (! filter_var($c['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw new LoginException('Google account email is not verified');
        }
        if (empty($c['sub']) || empty($c['email'])) {
            throw new LoginException('Invalid or expired Google credential');
        }

        return [
            'google_id' => (string) $c['sub'],
            'email' => (string) $c['email'],
            'full_name' => (string) (($c['name'] ?? '') !== '' ? $c['name'] : strstr($c['email'], '@', true)),
        ];
    }
}
