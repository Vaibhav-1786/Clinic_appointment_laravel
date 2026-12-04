<?php

namespace App\Http\Controllers;

use App\Services\Doctor\DoctorQrService;
use Illuminate\View\View;

/**
 * Public doctor profile reached from a QR code. Guests allowed. Only public professional information is passed to the view:
 * no mobile, e-mail, date of birth, registration number, address, internal id, login id, patient data or document paths.
 */
class PublicDoctorProfileController extends Controller
{
    public function __construct(private readonly DoctorQrService $qr) {}

    public function __invoke(string $token): View
    {
        $found = $this->qr->resolve($token);
        abort_if($found === null, 404);
        $d = $found['doctor'];

        return view('public.doctor-profile', [
            'profile' => [
                'name' => $d->full_name, 'specialization' => $d->specialization, 'qualification' => $d->qualification, 'experience_years' => $d->experience_years,
                'languages' => $d->languages_known, 'bio' => $d->bio,
            ],
            'clinics' => $found['clinics'],
            'verified' => $found['verified'],
        ]);
    }
}
