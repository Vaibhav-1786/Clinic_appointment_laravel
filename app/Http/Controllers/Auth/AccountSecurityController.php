<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Services\Auth\OtpService;
use App\Services\Auth\PasswordService;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AccountSecurityController extends Controller
{
    public function show(Request $request, OtpService $otp): View
    {
        return view('account.security', ['twoFactorEnabled' => $otp->isEnabled($request->user()->id)]);
    }

    public function changePassword(ChangePasswordRequest $request, PasswordService $passwords, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();
        if (! $passwords->verify($request->input('current_password'), $user->password_hash)) {
            return back()->withErrors(['current_password' => 'Current password incorrect'], 'password');
        }

        $user->password_hash = $passwords->make($request->input('new_password'));
        $user->password_changed_at = now();
        $user->save();

        // Keep THIS session alive, end every other session of the account.
        $request->session()->put('password_hash_'.Auth::getDefaultDriver(), $user->getAuthPassword());
        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        $request->session()->regenerate();
        $audit->log($user->id, $user->role, 'CHANGE_PASSWORD');

        return back()->with('status', __('auth.msg_password_changed'));
    }

    public function toggleTwoFactor(Request $request, PasswordService $passwords, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validateWithBag('twofactor', [
            'enabled' => ['required', 'boolean'],
            'current_password' => ['required', 'string'],
        ]);
        $user = $request->user();
        if (! $passwords->verify($data['current_password'], $user->password_hash)) {
            return back()->withErrors(['current_password' => 'Current password incorrect'], 'twofactor');
        }

        DB::table('two_factor_settings')->updateOrInsert(['user_id' => $user->id], ['enabled' => $data['enabled'] ? 1 : 0]);
        $audit->log($user->id, $user->role, 'TWO_FACTOR_TOGGLED', 'enabled='.($data['enabled'] ? 'true' : 'false'));

        return back()->with('status', $data['enabled'] ? __('auth.msg_2fa_on') : __('auth.msg_2fa_off'));
    }
}
