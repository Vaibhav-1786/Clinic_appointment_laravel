<?php

if (! function_exists('desk_route')) {
    /**
     * URL for a front-desk page. The shared receptionist views call this instead of hard-coding `receptionist.*`:
     * a doctor running a doctor-managed clinic is sent to the mirrored `doctor.desk.*` route, everyone else to `receptionist.*`
     * (so the receptionist workflow renders exactly as before).
     */
    function desk_route(string $name, mixed $parameters = [], bool $absolute = true): string
    {
        $prefix = auth()->user()?->role === 'doctor' ? 'doctor.desk.' : 'receptionist.';

        return route($prefix.$name, $parameters, $absolute);
    }
}

if (! function_exists('desk_routeIs')) {
    /** True when the current route is the given front-desk route under either prefix. */
    function desk_routeIs(string ...$patterns): bool
    {
        foreach ($patterns as $p) {
            if (request()->routeIs('receptionist.'.$p, 'doctor.desk.'.$p)) {
                return true;
            }
        }

        return false;
    }
}
