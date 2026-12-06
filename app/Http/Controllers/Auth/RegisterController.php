<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterPatientRequest;
use App\Models\Patient;
use App\Models\State;
use App\Models\User;
use App\Services\Auth\LoginService;
use App\Services\Auth\PasswordService;
use App\Services\AuditLogger;
use App\Support\RoleContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register', ['states' => State::query()->orderBy('name')->get(['id', 'name'])]);
    }

    public function store(RegisterPatientRequest $request, PasswordService $passwords, LoginService $login, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validated();

        [$user, $patient] = DB::transaction(function () use ($data, $passwords) {
            $user = new User(['email' => $data['email'], 'phone' => $data['mobile']]);
            $user->role = User::ROLE_PATIENT;               // fixed: never taken from input
            $user->password_hash = $passwords->make($data['password']);
            $user->is_active = true;
            $user->terms_consent_pending = true;            // brand-new patient: must accept Terms & Privacy before any patient page (EnsurePatientTermsAccepted)
            $user->save();

            $patient = Patient::create([
                'user_id' => $user->id,
                'patient_code' => $this->newPatientCode(),
                'full_name' => $data['full_name'],
                'dob' => $data['dob'] ?? null,
                'gender' => $data['gender'] ?? null,
                'address' => $data['address'] ?? null,
                'state_id' => $data['state_id'] ?? null,
                'city_id' => $data['city_id'] ?? null,
                'area_name' => $data['area_name'] ?? null,
                'blood_group' => $data['blood_group'] ?? null,
                'allergies' => $data['allergies'] ?? null,
                'emergency_contact' => $data['emergency_contact'] ?? null,
            ]);

            return [$user, $patient];
        });

        $audit->log($user->id, 'patient', 'REGISTER', "Patient {$patient->patient_code} registered");
        $login->complete($request, $user, 'patient', ['profile_id' => $patient->id, 'clinic_id' => null]);

        return redirect()->route('dashboard')->with('status', 'Welcome to ClinicConnect! Your patient ID is '.$patient->patient_code.'.');
    }

    /** First-time Terms & Privacy consent page (the modal). A patient who owes nothing is simply sent on to the dashboard. */
    public function terms(Request $request): View|RedirectResponse
    {
        if (! $request->user()->requiresTermsConsent()) {
            return redirect()->route('patient.dashboard');
        }
        $request->session()->reflash();                 // keep the registration "welcome" message alive until the patient has accepted

        return view('patient.terms');
    }

    /**
     * Records the acceptance on the server. The checkbox is validated here, not only in JavaScript. The row is locked and
     * re-checked, so a double submit or a second tab can never write a second acceptance.
     */
    public function acceptTerms(Request $request, AuditLogger $audit): RedirectResponse
    {
        if (! $request->boolean('accept_terms')) {
            throw ValidationException::withMessages(['accept_terms' => __('consent.must_accept')])->redirectTo(route('patient.terms.show'));
        }

        DB::transaction(function () use ($request, $audit) {
            $user = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if (! $user->requiresTermsConsent()) {
                return;                                  // already accepted (e.g. other tab): nothing more to record
            }
            $user->terms_consent_pending = false;
            $user->terms_accepted_at = now();
            $user->terms_version = User::TERMS_VERSION;
            $user->privacy_version = User::PRIVACY_VERSION;
            $user->consent_ip = $request->ip();
            $user->consent_user_agent = mb_substr((string) $request->userAgent(), 0, 255);
            $user->save();
            $audit->log($user->id, 'patient', 'CONSENT_TERMS_ACCEPTED', 'Terms v'.User::TERMS_VERSION.', Privacy v'.User::PRIVACY_VERSION);
        });
        $request->user()->refresh();                     // the authenticated user object must reflect what was just recorded

        $fallback = route('patient.dashboard');

        // Same-origin check + role scoping, exactly like the post-login redirect; anything foreign falls back to the dashboard.
        return redirect()->to(RoleContext::scopeUrl((string) $request->session()->pull('url.intended', $fallback), 'patient', $fallback))
            ->with('status', $request->session()->get('status', __('consent.accepted_status')));
    }

    /** Same "PAT" + 6 digits format as the original, with a collision check. */
    private function newPatientCode(): string
    {
        do {
            $code = 'PAT'.str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (Patient::query()->where('patient_code', $code)->exists());

        return $code;
    }
}
