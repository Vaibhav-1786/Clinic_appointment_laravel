<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\DoctorVerificationBadge;
use App\Services\Doctor\DoctorVerificationService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The doctor's own verification status (read-only: only an Admin can change it). */
class VerificationStatusController extends Controller
{
    public function __construct(private readonly DoctorVerificationService $verification) {}

    public function show(Request $request): View
    {
        $doctor = $request->user()->doctor;
        abort_if($doctor === null, 404);
        $this->authorize('viewVerification', $doctor);
        $badge = DoctorVerificationBadge::query()->where('doctor_id', $doctor->id)->where('badge_type', DoctorVerificationService::BADGE)->first();

        return view('doctor.verification.show', [
            'doctor' => $doctor, 'state' => $this->verification->state($doctor), 'badge' => $badge,
            'documents' => $doctor->doctorDocuments()->orderByDesc('id')->get(['id', 'doc_type', 'status', 'expiry_date', 'rejection_reason']),
        ]);
    }
}
