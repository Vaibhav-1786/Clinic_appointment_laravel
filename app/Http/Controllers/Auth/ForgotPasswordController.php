<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;
use Throwable;

class ForgotPasswordController extends Controller
{
        public function create(): View
    {
        return view('auth.forgot-password');
    }

    /** Always answers with the same message so the form cannot be used to discover registered e-mails. */
    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $request->validate(['email' => ['required', 'string', 'max:150']]);
        $email = trim($request->string('email')->toString());

        $user = User::query()->where('email', $email)->where('is_active', 1)->first();
        if ($user) {
            try {
                Password::sendResetLink(['email' => $email, 'is_active' => 1]);
                $audit->log($user->id, $user->role, 'PASSWORD_RESET_REQUESTED');
            } catch (Throwable $e) {
                Log::error('Password reset e-mail failed', ['user_id' => $user->id, 'exception' => $e::class]);
            }
        }

        return back()->with('status', __('auth.msg_reset_link_sent'));
    }
}
