<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\LoginException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\OtpVerifyRequest;
use App\Services\Auth\LoginService;
use App\Services\Auth\OtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TwoFactorChallengeController extends Controller
{
    public function __construct(private readonly OtpService $otp, private readonly LoginService $login) {}

    public function show(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('2fa.pending')) {
            return redirect()->to(\App\Support\RoleContext::loginUrl($request));
        }

        return view('auth.two-factor', ['minutes' => OtpService::TTL_MINUTES]);
    }

    public function verify(OtpVerifyRequest $request): RedirectResponse
    {
        $token = $request->session()->get('2fa.pending');
        if (! $token) {
            return redirect()->to(\App\Support\RoleContext::loginUrl($request))->with('error', __('auth.msg_session_expired'));
        }
        try {
            $result = $this->otp->verify($token, $request->string('otp')->toString());
        } catch (LoginException $e) {
            if (in_array($e->status, [400, 429, 403], true)) {
                $request->session()->forget(['2fa.pending', '2fa.role']);

                return redirect()->to(\App\Support\RoleContext::loginUrl($request))->with('error', $e->getMessage());
            }

            return back()->withErrors(['otp' => $e->getMessage()]);
        }

        $request->session()->forget(['2fa.pending', '2fa.role']);
        try {
            $this->login->assertReceptionistLoginAllowed($result['role'], isset($result['claims']['clinic_id']) ? (int) $result['claims']['clinic_id'] : null);
        } catch (LoginException $e) {
            return redirect()->to(\App\Support\RoleContext::loginUrl($request))->with('error', $e->getMessage());
        }
        $this->login->complete($request, $result['user'], $result['role'], $result['claims'], 'LOGIN_OTP_VERIFIED', (string) ($result['claims']['note'] ?? ''));

        return redirect()->to(\App\Support\RoleContext::scopeUrl((string) $request->session()->pull('url.intended', route('dashboard')), $result['role'], route('dashboard')));
    }

    public function resend(Request $request): RedirectResponse
    {
        $token = $request->session()->get('2fa.pending');
        if (! $token) {
            return redirect()->to(\App\Support\RoleContext::loginUrl($request));
        }
        try {
            $this->otp->resend($token);
        } catch (LoginException $e) {
            $request->session()->forget(['2fa.pending', '2fa.role']);

            return redirect()->to(\App\Support\RoleContext::loginUrl($request))->with('error', $e->getMessage());
        }

        return back()->with('status', __('auth.msg_code_resent'));
    }
}
