<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\PatientConsent;
use App\Services\Clinical\CrossClinicHistoryService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CrossClinicController extends Controller
{
    public function __construct(private readonly CrossClinicHistoryService $service) {}

    public function index(Request $request): View
    {
        return view('doctor.cross-clinic.index', ['consents' => $this->service->usableConsents($request->user())]);
    }

    public function show(Request $request, PatientConsent $consent): View
    {
        // Authorization lives in the service: recipient doctor + ACTIVE + unexpired + per-category grant, re-checked under a lock. Denials are logged.
        return view('doctor.cross-clinic.show', $this->service->history($request->user(), $consent) + ['patient' => $consent->patient]);
    }
}
