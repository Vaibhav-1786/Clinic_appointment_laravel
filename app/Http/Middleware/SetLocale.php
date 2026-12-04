<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Milestone 11: picks the display language for this request. Order: signed-in user's saved preference, then the session
 * (guests), then the default. Every candidate is validated against the supported list. The locale only changes display text,
 * date/number formats and e-mail language; it never changes authorization, validation rules or stored data.
 */
class SetLocale
{
    public static function supported(): array
    {
        return array_keys((array) config('clinicconnect.locales', ['en' => 'English']));
    }

    public function handle(Request $request, Closure $next): Response
    {
        $supported = self::supported();
        $candidates = [
            $request->user()?->preferred_language,
            $request->hasSession() ? $request->session()->get('locale') : null,
        ];
        $locale = config('app.fallback_locale', 'en');
        foreach ($candidates as $c) {
            if (is_string($c) && in_array($c, $supported, true)) {
                $locale = $c;
                break;
            }
        }
        app()->setLocale($locale);
        \Illuminate\Support\Facades\Date::setLocale($locale);

        return $next($request);
    }
}
