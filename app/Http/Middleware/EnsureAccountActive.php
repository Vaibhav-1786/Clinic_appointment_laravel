<?php

namespace App\Http\Middleware;

use App\Models\ClinicDoctor;
use App\Models\Receptionist;
use App\Services\Clinics\ClinicWorkflow;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Re-checks on every request that the account is still active and (for doctors/receptionists)
 * still belongs to the clinic selected at login. A deactivated user is signed out immediately,
 * which the original stateless-JWT design could not do.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user) {
            $clinicId = $request->session()->get('auth.clinic_id');
            $valid = (bool) $user->is_active;
            $message = __('auth.msg_session_invalid');

            if ($valid && $user->role === 'doctor') {
                $valid = $clinicId !== null && ClinicDoctor::query()
                    ->where('clinic_id', $clinicId)->where('status', 'active')
                    ->whereIn('doctor_id', $user->doctor()->select('id'))->exists();
            } elseif ($valid && $user->role === 'receptionist') {
                $valid = $clinicId !== null && Receptionist::query()
                    ->where('user_id', $user->id)->where('clinic_id', $clinicId)->where('is_active', 1)->exists();
                // The clinic switched to "no receptionist" while this session was open: end it with the reason. Nothing is deleted.
                if ($valid && app(ClinicWorkflow::class)->isDoctorManaged((int) $clinicId)) {
                    $valid = false;
                    $message = __('auth.msg_receptionist_clinic_disabled');
                }
            }

            if (! $valid) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->to(\App\Support\RoleContext::loginUrl($request))->with('error', $message);
            }
        }

        return $next($request);
    }
}
