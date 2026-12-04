<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\LoginException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\EmailLoginRequest;
use App\Http\Requests\Auth\StaffLoginRequest;
use App\Models\City;
use App\Models\State;
use App\Services\Auth\GoogleAuthService;
use App\Services\Auth\LoginOutcome;
use App\Services\Auth\LoginService;
use App\Services\AuditLogger;
use App\Support\RoleContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LoginController extends Controller
{
    /** Portal definitions: title and identifier fields per role. */
    private const PORTALS = [
        'patient' => ['title' => 'Patient login', 'icon' => 'bi-person-heart', 'fields' => 'email'],
        'doctor' => ['title' => 'Doctor login', 'icon' => 'bi-heart-pulse', 'fields' => 'staff', 'idLabel' => 'Doctor ID'],
        'receptionist' => ['title' => 'Receptionist login', 'icon' => 'bi-clipboard2-pulse', 'fields' => 'staff', 'idLabel' => 'Receptionist ID'],
        'admin' => ['title' => 'Administrator login', 'icon' => 'bi-shield-lock', 'fields' => 'email'],
    ];

    public function __construct(private readonly LoginService $login, private readonly AuditLogger $audit) {}

    public function show(string $role, GoogleAuthService $google): View
    {
        abort_unless(isset(self::PORTALS[$role]), 404);

        return view('auth.login', [
            'role' => $role,
            'portal' => self::PORTALS[$role],
            'googleClientId' => $role === 'patient' && $google->isConfigured() ? config('services.google.client_id') : null,
            'cities' => $role === 'patient' ? City::query()->orderBy('name')->get(['id', 'name', 'state_id']) : collect(),
        ]);
    }

    public function patient(EmailLoginRequest $request): RedirectResponse
    {
        return $this->handle($request, 'patient', fn () => $this->login->attemptPatient(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->filled('city_id') ? (int) $request->input('city_id') : null,
        ), 'email');
    }

    public function admin(EmailLoginRequest $request): RedirectResponse
    {
        return $this->handle($request, 'admin', fn () => $this->login->attemptAdmin(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
        ), 'email');
    }

    public function doctor(StaffLoginRequest $request): RedirectResponse
    {
        return $this->handle($request, 'doctor', fn () => $this->login->attemptDoctor(
            $request->string('staff_id')->toString(),
            $request->string('clinic_id')->toString(),
            $request->string('password')->toString(),
        ), 'staff_id');
    }

    public function receptionist(StaffLoginRequest $request): RedirectResponse
    {
        return $this->handle($request, 'receptionist', fn () => $this->login->attemptReceptionist(
            $request->string('staff_id')->toString(),
            $request->string('clinic_id')->toString(),
            $request->string('password')->toString(),
        ), 'staff_id');
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        $role = $user?->role;   // captured before the session is invalidated
        if ($user) {
            $this->audit->log($user->id, $user->role, 'LOGOUT');
        }
        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Send the user to their own role's login page; unknown/missing role falls back to the existing /login forwarder.
        $target = RoleContext::isRole($role) ? route('login.show', $role) : route('login');

        return redirect()->to($target)->with('status', __('auth.msg_logged_out'));
    }

    private function handle(Request $request, string $role, callable $attempt, string $errorField): RedirectResponse
    {
        try {
            /** @var LoginOutcome $outcome */
            $outcome = $attempt();
        } catch (LoginException $e) {
            return back()->withInput($request->except('password'))->withErrors([$errorField => $e->getMessage()]);
        }

        if ($outcome->needsTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put('2fa.pending', $outcome->pendingToken);
            $request->session()->put('2fa.role', $role);

            return redirect()->route('2fa.challenge');
        }

        $this->login->complete($request, $outcome->user, $role, $outcome->claims, 'LOGIN', (string) ($outcome->claims['note'] ?? ''));

        return redirect()->to(RoleContext::scopeUrl((string) $request->session()->pull('url.intended', route('dashboard')), $role, route('dashboard')));
    }
}
