<?php

namespace App\Http\Middleware;

use App\Support\RoleContext;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Stock CSRF protection (token check, same-origin checks) - only the JS-readable XSRF-TOKEN cookie is named
 * per role so one role's tab can never overwrite the token another role's tab would send.
 */
class RoleAwareForgeryProtection extends PreventRequestForgery
{
    protected function newCookie($request, $config)
    {
        return new Cookie(
            RoleContext::xsrfCookieName(RoleContext::fromRequest($request)),
            $request->session()->token(),
            $this->availableAt(60 * $config['lifetime']),
            $config['path'],
            $config['domain'],
            $config['secure'],
            false,
            false,
            $config['same_site'] ?? null,
            $config['partitioned'] ?? false
        );
    }
}
