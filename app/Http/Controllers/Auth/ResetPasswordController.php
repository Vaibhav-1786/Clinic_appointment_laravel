<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Services\Auth\PasswordService;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class ResetPasswordController extends Controller
{
    public function create(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function store(ResetPasswordRequest $request, PasswordService $passwords, AuditLogger $audit): RedirectResponse
    {
        $role = 'patient';
        $reset = function (User $user, string $password) use ($passwords, $audit, &$role) {
            $role = in_array($user->role, ['patient', 'doctor', 'receptionist', 'admin'], true) ? $user->role : 'patient';
            $user->password_hash = $passwords->make($password);
            $user->password_changed_at = now();
            $user->reset_token = null;                 // legacy plaintext columns are never used again
            $user->reset_token_expires = null;
            $user->save();

            // Both token kinds die with the first successful password change (no reuse of a sibling link).
            foreach (['users', 'onboarding'] as $broker) {
                Password::broker($broker)->deleteToken($user);
            }
            // Sign the account out everywhere (sessions are server-side).
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $audit->log($user->id, $user->role, 'PASSWORD_RESET_COMPLETED');
        };
        $credentials = ['email' => $request->input('email'), 'password' => $request->input('password'), 'password_confirmation' => $request->input('password_confirmation'), 'token' => $request->input('token'), 'is_active' => 1];

        // The same form serves forgot-password links and first-time "set your password" onboarding links; each lives in
        // its own broker/table (own expiry), and a token only ever validates against the broker that issued it.
        $status = Password::broker('users')->reset($credentials, $reset);
        if ($status === Password::INVALID_TOKEN) {
            $status = Password::broker('onboarding')->reset($credentials, $reset);
        }

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login.show', $role)->with('status', __('auth.msg_password_reset_done'));
        }

        return back()->withInput($request->only('email'))
            ->withErrors(['email' => __('auth.msg_reset_link_invalid')]);
    }
}
