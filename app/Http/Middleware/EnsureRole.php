<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage: ->middleware('role:admin') or 'role:doctor,receptionist'. Enforced server-side on every request. */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->guest(\App\Support\RoleContext::loginUrl($request));
        }
        abort_unless(in_array($user->role, $roles, true), 403, 'You do not have access to this area.');

        return $next($request);
    }
}
