<?php

namespace App\Http\Controllers\PatientExtras;

use App\Http\Controllers\Controller;
use App\Models\SosAlert;
use App\Services\Clinics\FrontDesk;
use App\Services\PatientExtras\SosService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Front-desk follow-up of in-app assistance requests of THEIR clinic only. No clinical records are shown.
 * "Front desk" = a receptionist (clinic that uses receptionists) or a doctor of a doctor-managed clinic, decided by FrontDesk; the same
 * actions are mirrored for doctors under doctor/desk/sos (routes/doctor_desk.php).
 */
class StaffSosController extends Controller
{
    public function __construct(private readonly SosService $svc, private readonly FrontDesk $desk) {}

    public function index(Request $request): View
    {
        abort_unless($this->desk->isDeskStaff($request->user()), 403);
        $clinicId = $this->desk->sessionClinicId();

        return view('patient-extras.sos.staff', ['alerts' => SosAlert::query()->where('clinic_id', $clinicId)->with('patient.user', 'events')
            ->orderByRaw("FIELD(status,'SENT','ACKNOWLEDGED','RESOLVED','CANCELLED')")->orderByDesc('id')->paginate(20), 'svc' => $this->svc]);
    }

    public function acknowledge(Request $request, SosAlert $sos): RedirectResponse
    {
        $this->svc->acknowledge($sos, $request->user(), $request->validate(['note' => ['nullable', 'string', 'max:250']])['note'] ?? null);

        return back()->with('status', 'Marked as acknowledged.');
    }

    public function resolve(Request $request, SosAlert $sos): RedirectResponse
    {
        $this->svc->resolve($sos, $request->user(), $request->validate(['note' => ['nullable', 'string', 'max:250']])['note'] ?? null);

        return back()->with('status', 'Marked as resolved.');
    }
}
