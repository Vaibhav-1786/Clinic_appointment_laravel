<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\LoginException;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\User;
use App\Services\Auth\GoogleAuthService;
use App\Services\Auth\LoginService;
use App\Services\Auth\OtpService;
use App\Services\Auth\PasswordService;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * "Continue with Google" — PATIENTS ONLY. The role is hard-coded; a doctor/receptionist/admin
 * account can never be created or logged in through this endpoint (same rule as the original).
 * Called with fetch() and the normal X-CSRF-TOKEN header: CSRF protection is NOT bypassed.
 */
class GoogleLoginController extends Controller
{
    public function store(Request $request, GoogleAuthService $google, LoginService $login, OtpService $otp, PasswordService $passwords, AuditLogger $audit): JsonResponse
    {
        try {
            $info = $google->verify($request->input('credential'));

            $user = User::query()->where('google_id', $info['google_id'])->where('role', User::ROLE_PATIENT)->first();
            if (! $user) {
                $byEmail = User::query()->where('email', $info['email'])->first();
                if ($byEmail) {
                    if ($byEmail->role !== User::ROLE_PATIENT) {
                        throw new LoginException('This email is already registered for a different account type', 409);
                    }
                    $byEmail->google_id = $info['google_id'];      // link the verified Google identity
                    $byEmail->save();
                    $user = $byEmail;
                }
            }
            if (! $user) {
                [$user, $code] = DB::transaction(function () use ($info, $passwords) {
                    $u = new User(['email' => $info['email']]);
                    $u->role = User::ROLE_PATIENT;
                    $u->google_id = $info['google_id'];
                    $u->password_hash = $passwords->make(Str::random(64));   // unusable random password
                    $u->is_active = true;
                    $u->terms_consent_pending = true;   // genuinely new account (decided here, on the server): Terms & Privacy must be accepted first
                    $u->save();
                    $code = 'PAT'.str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                    Patient::create(['user_id' => $u->id, 'patient_code' => $code, 'full_name' => $info['full_name']]);

                    return [$u, $code];
                });
                $audit->log($user->id, 'patient', 'REGISTER_GOOGLE', "Patient {$code} registered via Google");
            }
            if (! $user->is_active) {
                throw new LoginException(__('auth.msg_account_disabled'), 403);
            }
            $patient = Patient::query()->where('user_id', $user->id)->firstOrFail();
            $claims = ['profile_id' => $patient->id, 'clinic_id' => null];

            if ($otp->isEnabled($user->id)) {
                $request->session()->regenerate();
                $request->session()->put('2fa.pending', $otp->start($user, 'patient', $claims));
                $request->session()->put('2fa.role', 'patient');

                return response()->json(['redirect' => route('2fa.challenge')]);
            }
            $login->complete($request, $user, 'patient', $claims, 'LOGIN_GOOGLE');

            return response()->json(['redirect' => route('dashboard')]);
        } catch (LoginException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        }
    }
}
