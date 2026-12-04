<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessIdRecoveryRequest;
use App\Services\Auth\IdRecoveryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class IdRecoveryController extends Controller
{
    public function create(string $kind): View
    {
        abort_unless(isset(IdRecoveryService::FORM_SLUGS[$kind]), 404);

        return view('auth.id-recovery-request', ['kind' => $kind]);
    }

    /** Always the same answer, whether or not an account matches. */
    public function store(Request $request, string $kind): RedirectResponse
    {
        abort_unless(isset(IdRecoveryService::FORM_SLUGS[$kind]), 404);
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:150']]);
        ProcessIdRecoveryRequest::dispatch(IdRecoveryService::FORM_SLUGS[$kind], trim($data['email']));

        return back()->with('status', __('recovery.generic_response'));
    }

    /** Opening the e-mail link does NOT consume it (mail scanners / link previews issue GETs). */
    public function show(string $token, IdRecoveryService $svc): Response
    {
        $usable = strlen($token) <= 100 && $svc->isUsable($token);

        return $this->noStore(response()->view('auth.id-recovery-confirm', ['token' => $token, 'usable' => $usable]));
    }

    public function reveal(string $token, IdRecoveryService $svc): Response
    {
        $result = strlen($token) <= 100 ? $svc->consume($token) : null;

        return $this->noStore(response()->view('auth.id-recovery-result', ['result' => $result]));
    }

    private function noStore(Response $r): Response
    {
        $r->headers->set('Cache-Control', 'no-store, private');
        $r->headers->set('Referrer-Policy', 'no-referrer');

        return $r;
    }
}
