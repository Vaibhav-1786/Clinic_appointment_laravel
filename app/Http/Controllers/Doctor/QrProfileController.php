<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Services\Doctor\DoctorQrService;
use App\Services\Doctor\DoctorVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** The signed-in doctor's own QR profile. No id in any URL: the doctor is always the session user's. */
class QrProfileController extends Controller
{
    public function __construct(private readonly DoctorQrService $qr, private readonly DoctorVerificationService $verification) {}

    public function show(Request $request): View
    {
        $doctor = $request->user()->doctor;
        abort_if($doctor === null, 404);
        $qr = $this->qr->ensure($doctor);

        return view('doctor.qr.show', [
            'doctor' => $doctor, 'qr' => $qr, 'url' => $qr ? $this->qr->publicUrl($qr) : null, 'baseUrlOk' => $this->qr->baseUrl() !== null,
            'svg' => $qr ? $this->qr->svg($qr, 'QR code for Dr. '.$doctor->full_name) : null,
            'visible' => $qr && $qr->is_active && $this->qr->publicClinics($doctor)->isNotEmpty(),
            'verification' => $this->verification->state($doctor),
        ]);
    }

    public function image(Request $request): Response
    {
        $doctor = $request->user()->doctor;
        abort_if($doctor === null, 404);
        $qr = $this->qr->ensure($doctor);
        abort_if($qr === null, 404);
        $svg = $this->qr->svg($qr, 'QR code for Dr. '.$doctor->full_name);
        abort_if($svg === null, 503, 'The public address of this site is not configured.');
        $headers = ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($request->boolean('download')) {
            $headers['Content-Disposition'] = 'attachment; filename="doctor-qr-profile.svg"';
        }

        return response($svg, 200, $headers);
    }

    public function regenerate(Request $request): RedirectResponse
    {
        $doctor = $request->user()->doctor;
        abort_if($doctor === null, 404);
        $this->qr->regenerate($doctor, $request->user());

        return redirect()->route('doctor.qr.show')->with('status', 'A new QR code was created. Printed copies of the old code no longer work.');
    }

    public function toggle(Request $request): RedirectResponse
    {
        $doctor = $request->user()->doctor;
        abort_if($doctor === null, 404);
        $data = $request->validate(['active' => ['required', 'boolean']]);
        $this->qr->setActive($doctor, (bool) $data['active'], $request->user());

        return redirect()->route('doctor.qr.show')->with('status', $data['active'] ? 'Your public profile is on.' : 'Your public profile is off. The QR code now shows a "not available" page.');
    }
}
