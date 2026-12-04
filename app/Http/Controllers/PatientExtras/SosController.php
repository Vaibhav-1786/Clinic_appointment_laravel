<?php

namespace App\Http\Controllers\PatientExtras;

use App\Http\Controllers\Controller;
use App\Models\SosAlert;
use App\Services\PatientExtras\SosService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Patient side of the in-app assistance request. Always scoped to the signed-in patient's own requests. */
class SosController extends Controller
{
    public function __construct(private readonly SosService $svc) {}

    public function index(Request $request): View
    {
        $p = $request->user()->patient;
        abort_unless($p, 403);

        $open = $this->svc->openFor($p)?->load('clinic:id,name', 'events');
        $history = SosAlert::query()->where('patient_id', $p->id)->with('clinic:id,name', 'events')->orderByDesc('id')->limit(15)->get();

        return view('patient-extras.sos.index', [
            'open' => $open, 'history' => $history, 'patient' => $p,
            'clinics' => $open ? collect() : $this->svc->clinicsFor($p),
            'alertFailed' => $open ? $this->svc->alertFailed($open) : false,
            'svc' => $this->svc,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $p = $request->user()->patient;
        abort_unless($p, 403);
        $d = $request->validate(['note' => ['nullable', 'string', 'max:250'], 'confirm' => ['accepted'], 'clinic_id' => ['nullable', 'integer']]);
        $r = $this->svc->create($p, $request->user(), $d['note'] ?? null, isset($d['clinic_id']) ? (int) $d['clinic_id'] : null);

        if (! $r['created']) {
            return redirect()->route('patient.sos.index')->with('status', 'You already have an open request; no duplicate was created.');
        }
        if ($r['notified'] === 0) {
            return redirect()->route('patient.sos.index')->with('error', 'Your request was saved and is listed for the clinic front desk, but we could not alert staff. Please also contact the clinic directly. In an emergency, call your local emergency number.');
        }

        return redirect()->route('patient.sos.index')->with('status', 'Your in-app request was sent to the clinic front desk. Staff response is not guaranteed.');
    }

    public function cancel(Request $request, SosAlert $sos): RedirectResponse
    {
        $this->svc->cancel($sos, $request->user());

        return redirect()->route('patient.sos.index')->with('status', 'Request cancelled.');
    }
}
