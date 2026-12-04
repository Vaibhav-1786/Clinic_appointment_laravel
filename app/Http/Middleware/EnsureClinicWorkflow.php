<?php

namespace App\Http\Middleware;

use App\Services\Clinics\ClinicWorkflow;
use App\Services\Clinics\FrontDesk;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Backend gate for the clinic-level receptionist setting. The clinic always comes from the SERVER-SIDE session (never the request).
 *
 *   clinic.workflow:receptionist  routes that only make sense where the clinic USES receptionists (create / assign receptionists).
 *                                 Refused with 403 (GET: redirected to Settings with the reason) when the clinic is doctor-managed.
 *   clinic.workflow:doctor        routes that only exist where the doctor runs the front desk (the "Front desk" pages).
 *                                 Refused with 403 unless the signed-in doctor belongs to a doctor-managed clinic.
 */
class EnsureClinicWorkflow
{
    public function __construct(private readonly ClinicWorkflow $workflow, private readonly FrontDesk $desk) {}

    public function handle(Request $request, Closure $next, string $mode): Response
    {
        $clinicId = $request->hasSession() && $request->session()->get('auth.clinic_id') !== null ? (int) $request->session()->get('auth.clinic_id') : null;

        if ($mode === 'receptionist' && $this->workflow->isDoctorManaged($clinicId)) {
            $msg = __('clinic.msg_receptionists_disabled');
            if ($request->isMethod('GET') && ! $request->expectsJson() && $request->user()?->role === 'doctor') {
                return redirect()->route('doctor.settings.show')->with('error', $msg);
            }
            abort(403, $msg);
        }
        if ($mode === 'doctor' && ! $this->desk->isDeskDoctor($request->user())) {
            abort(403, __('clinic.msg_desk_unavailable'));
        }

        return $next($request);
    }
}
