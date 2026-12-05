<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Role context for independent multi-role sessions in ONE browser.
 *
 * Browser cookies are shared by every tab of an origin, so the server must decide - from the URL alone -
 * which role a request belongs to and therefore which session cookie to read and write:
 *
 *   /login/{role}, /{role}/...           -> role is in the path already (natural URLs)
 *   /{role}/_/{shared path}              -> shared pages (notifications, invoices, appointment detail, ...)
 *                                           reached from a role's tab; the "/{role}/_" marker is stripped
 *                                           before routing, so every existing route/controller is unchanged
 *   /register, /auth/google              -> patient (only patients self-register)
 *
 * Each role has its own session cookie (config session.role_cookies). Requests with no role context
 * (home page, clinic discovery, password reset) use the default guest cookie.
 */
final class RoleContext
{
    public const ROLES = ['patient', 'doctor', 'receptionist', 'admin'];

    /** Path segment that marks "shared page, scoped to the role in front of it". */
    public const MARKER = '_';

    /** First path segments that are never role-scoped (the /login forwarder, static assets, health check). */
    private const UNSCOPED = ['login', 'build', 'images', 'icons', 'storage', 'up', 'sw.js', 'manifest.webmanifest', 'favicon.ico', 'offline.html', 'robots.txt'];

    /** Authenticated shared pages that older links / stored notification links may still point at without a role. */
    public const LEGACY_SHARED = ['dashboard', 'account', 'appointments', 'consultations', 'invoices', 'insurance-documents', 'notifications', 'patients', 'payments', 'prescriptions', 'voice-messages'];

    public static function isRole(?string $value): bool
    {
        return $value !== null && in_array($value, self::ROLES, true);
    }

    /** The role context resolved for this request by ScopeRoleContext (null = guest/default context). */
    public static function fromRequest(?Request $request = null): ?string
    {
        $request ??= request();
        $role = $request->attributes->get('cc.role');

        return self::isRole($role) ? $role : null;
    }

    /**
     * Parse a path (as seen by the browser, without base path).
     *
     * @return array{role: ?string, internal: ?string} role = context role; internal = path to route to when a
     *                                                 "/{role}/_" marker had to be stripped (null = route as is)
     */
    public static function parse(string $path): array
    {
        $segments = array_values(array_filter(explode('/', trim($path, '/')), fn ($s) => $s !== ''));
        $first = $segments[0] ?? null;

        if (self::isRole($first)) {
            if (($segments[1] ?? null) === self::MARKER) {
                return ['role' => $first, 'internal' => '/'.implode('/', array_slice($segments, 2))];
            }

            return ['role' => $first, 'internal' => null];
        }
        if ($first === 'login' && self::isRole($segments[1] ?? null)) {
            return ['role' => $segments[1], 'internal' => null];
        }
        if ($first === 'register' || ($first === 'auth' && ($segments[1] ?? null) === 'google')) {
            return ['role' => 'patient', 'internal' => null];
        }

        return ['role' => null, 'internal' => null];
    }

    /** Name of the session cookie for a role context (null = the default guest cookie). */
    public static function cookieName(?string $role): string
    {
        if ($role !== null && self::isRole($role)) {
            $name = config('session.role_cookies.'.$role);
            if (is_string($name) && $name !== '') {
                return $name;
            }
        }

        return (string) config('session.cookie');
    }

    /** Name of the XSRF-TOKEN cookie for a role context (keeps the JS-readable token per role too). */
    public static function xsrfCookieName(?string $role): string
    {
        return $role !== null && self::isRole($role) ? 'XSRF-TOKEN-'.$role : 'XSRF-TOKEN';
    }

    /** True when a generated path must be prefixed with "/{role}/_" while a role context is active. */
    private static function needsScope(string $path): bool
    {
        $segments = array_values(array_filter(explode('/', trim($path, '/')), fn ($s) => $s !== ''));
        $first = $segments[0] ?? null;
        if ($first === null) {
            return true;                                   // home page
        }
        if (self::isRole($first) || in_array($first, self::UNSCOPED, true) || $first === 'register') {
            return false;
        }

        return ! ($first === 'auth' && ($segments[1] ?? null) === 'google');
    }

    /** Prefix a generated app path (with optional query string) with the role marker. */
    public static function scopePath(string $path, ?string $role): string
    {
        if ($role === null || ! self::isRole($role)) {
            return $path;
        }
        $pathOnly = explode('?', explode('#', $path, 2)[0], 2)[0];
        if (! self::needsScope($pathOnly)) {
            return $path;
        }
        $tail = '/'.ltrim($path, '/');
        if ($tail === '/' || str_starts_with($tail, '/?') || str_starts_with($tail, '/#')) {
            return '/'.$role.'/'.self::MARKER.substr($tail, 1);
        }

        return '/'.$role.'/'.self::MARKER.$tail;
    }

    /** Scope a full same-origin URL (e.g. a stored "intended" URL) to a role; foreign URLs are replaced by $fallback. */
    public static function scopeUrl(string $url, string $role, string $fallback): string
    {
        $root = rtrim(request()->root(), '/');
        if (! str_starts_with($url, $root.'/') && $url !== $root) {
            return $fallback;
        }

        return $root.self::scopePath(substr($url, strlen($root)) ?: '/', $role);
    }

    /** Login page a signed-out visitor of this request should be sent to. */
    public static function loginUrl(?Request $request = null): string
    {
        $role = self::fromRequest($request);

        return route('login.show', $role ?? 'patient');
    }
}
