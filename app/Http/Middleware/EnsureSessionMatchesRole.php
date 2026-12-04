<?php

namespace App\Http\Middleware;

use App\Support\RoleContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Defence in depth for role-scoped sessions: a session that was signed in as one role must never be served
 * under another role's URL space (for example after someone copies a cookie value between cookie names).
 * Such a session is destroyed and the visitor is sent to the login page of the role they asked for.
 */
class EnsureSessionMatchesRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $context = RoleContext::fromRequest($request);
        $bound = $request->hasSession() ? $request->session()->get('auth.role') : null;

        if ($context !== null && $bound !== null && $bound !== $context) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login.show', $context);
        }

        return $next($request);
    }
}
