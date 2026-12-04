<?php

namespace App\Http\Middleware;

use App\Support\RoleContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Global middleware (runs before routing and before the session starts).
 *
 * 1. Works out the role context of the request from its URL (see RoleContext) and stores it on the request.
 * 2. Strips the "/{role}/_" marker from shared-page URLs so the existing routes match unchanged.
 * 3. Old-style links to shared pages (no role in the URL, e.g. bookmarks or stored notification links) are
 *    redirected to their role-scoped URL when it is unambiguous which role's session cookie is meant.
 *
 * Nothing here authenticates anyone: it only chooses WHICH session is consulted. Authentication and
 * authorization are still done by the auth / role middleware against that session.
 */
class ScopeRoleContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $parsed = RoleContext::parse($request->getPathInfo());
        $role = $parsed['role'];

        if ($role === null && $request->isMethod('GET') && ! $request->expectsJson()) {
            $legacy = $this->legacyRedirect($request);
            if ($legacy) {
                return redirect()->to($legacy);
            }
        }

        if ($parsed['internal'] !== null) {
            $request = $this->rewritePath($request, $parsed['internal']);
        }
        $request->attributes->set('cc.role', $role);

        return $next($request);
    }

    private function rewritePath(Request $request, string $internal): Request
    {
        $query = (string) $request->server->get('QUERY_STRING', '');
        $server = $request->server->all();
        $server['REQUEST_URI'] = $request->getBaseUrl().$internal.($query !== '' ? '?'.$query : '');
        unset($server['PATH_INFO']);

        $rewritten = $request->duplicate(null, null, null, null, null, $server);
        app()->instance('request', $rewritten);

        return $rewritten;
    }

    /** Role-less link to a shared authenticated page: pick the role from the Referer, or the only signed-in role cookie. */
    private function legacyRedirect(Request $request): ?string
    {
        $first = explode('/', trim($request->getPathInfo(), '/'))[0] ?? '';
        if (! in_array($first, RoleContext::LEGACY_SHARED, true)) {
            return null;
        }

        $present = array_values(array_filter(RoleContext::ROLES, fn ($r) => $request->cookies->has(RoleContext::cookieName($r))));
        if ($present === []) {
            return null;
        }

        $chosen = null;
        $referer = (string) $request->headers->get('referer', '');
        if ($referer !== '' && str_starts_with($referer, $request->getSchemeAndHttpHost())) {
            $refPath = (string) parse_url($referer, PHP_URL_PATH);
            $base = $request->getBaseUrl();
            $refRole = RoleContext::parse($base !== '' && str_starts_with($refPath, $base) ? substr($refPath, strlen($base)) : $refPath)['role'];
            if ($refRole && in_array($refRole, $present, true)) {
                $chosen = $refRole;
            }
        }
        if ($chosen === null && count($present) === 1) {
            $chosen = $present[0];
        }
        if ($chosen === null) {
            return null;
        }

        return $request->getSchemeAndHttpHost().$request->getBaseUrl().RoleContext::scopePath($request->getPathInfo(), $chosen)
            .($request->getQueryString() !== null ? '?'.$request->getQueryString() : '');
    }
}
