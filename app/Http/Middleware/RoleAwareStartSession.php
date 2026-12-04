<?php

namespace App\Http\Middleware;

use App\Support\RoleContext;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;

/**
 * Laravel's StartSession, except that the session cookie is chosen by the request's role context
 * (clinicconnect-patient-session, -doctor-, -receptionist-, -admin-; default cookie for guests).
 * Everything else - database store, encryption, regeneration on login, expiry, SameSite/Secure/HttpOnly - is
 * the stock behaviour driven by config/session.php, so each role gets its own independent session.
 */
class RoleAwareStartSession extends StartSession
{
    public function getSession(Request $request)
    {
        return tap($this->manager->driver(), function (Session $session) use ($request) {
            $session->setName(RoleContext::cookieName(RoleContext::fromRequest($request)));
            $session->setId($request->cookies->get($session->getName()));
        });
    }
}
