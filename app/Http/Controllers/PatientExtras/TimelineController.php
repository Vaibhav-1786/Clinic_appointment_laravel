<?php

namespace App\Http\Controllers\PatientExtras;

use App\Http\Controllers\Controller;
use App\Models\FamilyMember;
use App\Services\PatientExtras\HealthTimelineService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TimelineController extends Controller
{
    public function __construct(private readonly HealthTimelineService $svc) {}

    public function index(Request $request): View
    {
        $patient = $request->user()->patient;
        $f = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'types' => ['nullable', 'array'], 'types.*' => ['string'], 'member' => ['nullable', 'integer']]);
        $member = null;
        if (! empty($f['member'])) {
            $member = FamilyMember::query()->where('patient_id', $patient->id)->where('is_active', 1)->findOrFail((int) $f['member']);   // someone else's member id => 404
        }

        return view('patient-extras.timeline', [
            'events' => $this->svc->page($patient, $member?->id, $f, max(1, (int) $request->query('page', 1))), 'family' => FamilyMember::query()->where('patient_id', $patient->id)->where('is_active', 1)->orderBy('full_name')->get(),
            'member' => $member, 'hidden' => $this->svc->unattributableCount($patient), 'filters' => $f, 'types' => HealthTimelineService::TYPES,
        ]);
    }
}
