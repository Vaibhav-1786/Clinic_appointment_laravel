<?php

use Illuminate\Support\Facades\Route;

/*
 * Doctor-managed clinics ("Does your clinic require a receptionist?" = NO): the doctor's "Front desk" pages.
 *
 * Every receptionist operational route (requests, appointments, queue / OPD, walk-ins, waitlist, phone booking, holidays, billing,
 * insurance view, SOS, reminders) is mirrored under  /doctor/desk/...  with the route-name prefix
 * `doctor.desk.`, pointing at the SAME controller actions. No business logic is duplicated; the controllers get the doctor's
 * DoctorDeskActor from ActorContext::desk() and the services/policies scope it to the doctor's own clinic and patients.
 *
 * Generated from the receptionist routes so the two can never drift apart. Included LAST from web.php.
 * Access = auth + active account + role:doctor + clinic.workflow:doctor (403 unless the doctor's session clinic is doctor-managed).
 * Receptionist-only items that make no sense for a doctor (dashboard, own vitals/checklist routes) are skipped.
 */
$skip = ['receptionist.dashboard', 'receptionist.vitals.store', 'receptionist.checklist.show', 'receptionist.checklist.status'];

Route::middleware(['auth', 'auth.session', 'account.active', 'role:doctor', 'clinic.workflow:doctor'])->group(function () use ($skip) {
    foreach (Route::getRoutes()->getRoutes() as $r) {
        $name = (string) $r->getName();
        if (! str_starts_with($name, 'receptionist.') || in_array($name, $skip, true)) {
            continue;
        }
        $uri = 'doctor/desk/'.preg_replace('#^receptionist/#', '', $r->uri());
        $keep = array_values(array_filter((array) $r->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'throttle:')));
        $new = Route::match($r->methods(), $uri, $r->getAction('uses'))->name('doctor.desk.'.substr($name, strlen('receptionist.')));
        if ($keep) {
            $new->middleware($keep);
        }
        foreach ($r->wheres as $param => $regex) {
            $new->where($param, $regex);
        }
    }
});
