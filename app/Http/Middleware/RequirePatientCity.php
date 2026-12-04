<?php

namespace App\Http\Middleware;

use App\Services\Patients\PatientLocationScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Patient pages that pick a clinic (booking, waitlist) need the patient's saved city: it is the default location scope.
 * Without one the patient is asked to complete their profile location instead of being shown clinics from every city.
 */
class RequirePatientCity
{
    public function __construct(private readonly PatientLocationScope $location) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user !== null && $user->role === 'patient' && ! $this->location->hasCity($user->patient)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => PatientLocationScope::MESSAGE_NO_CITY], 422);
            }

            return redirect()->route('patient.profile.edit')->with('error', PatientLocationScope::MESSAGE_NO_CITY);
        }

        return $next($request);
    }
}
