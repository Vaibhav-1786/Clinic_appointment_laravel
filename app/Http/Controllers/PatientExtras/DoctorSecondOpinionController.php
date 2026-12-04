<?php

namespace App\Http\Controllers\PatientExtras;

use App\Http\Controllers\Controller;
use App\Models\PatientMessage;
use App\Models\SecondOpinionRecord;
use App\Models\SecondOpinionRequest;
use App\Services\PatientExtras\SecondOpinionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Doctor side: only requests addressed to THIS doctor. Protected record content is read through ConsentService on every page view. */
class DoctorSecondOpinionController extends Controller
{
    public function __construct(private readonly SecondOpinionService $svc) {}

    public function index(Request $request): View
    {
        $doc = $request->user()->doctor;

        return view('patient-extras.doctor.second-opinions', ['requests' => SecondOpinionRequest::query()->where('target_doctor_id', $doc?->id)->with('patient')->orderByDesc('id')->paginate(15)]);
    }

    public function show(Request $request, SecondOpinionRequest $secondOpinion): View
    {
        $this->mine($request, $secondOpinion);
        $records = $secondOpinion->status === 'ACCEPTED' ? $this->svc->recordsFor($request->user(), $secondOpinion) : null;

        return view('patient-extras.doctor.second-opinion-show', ['r' => $secondOpinion->load('patient'), 'records' => $records,
            'selected' => SecondOpinionRecord::query()->where('request_id', $secondOpinion->id)->get()->groupBy('record_type')->map->count()]);
    }

    public function accept(Request $request, SecondOpinionRequest $secondOpinion): RedirectResponse
    {
        $this->svc->accept($request->user(), $secondOpinion);

        return back()->with('status', 'Request accepted. You can now review the records the patient chose to share.');
    }

    public function decline(Request $request, SecondOpinionRequest $secondOpinion): RedirectResponse
    {
        $d = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        $this->svc->decline($request->user(), $secondOpinion, $d['note'] ?? null);

        return redirect()->route('doctor.second-opinions.index')->with('status', 'Request declined.');
    }

    public function respond(Request $request, SecondOpinionRequest $secondOpinion): RedirectResponse
    {
        $d = $request->validate(['opinion_text' => ['required', 'string', 'max:8000']]);
        $this->svc->complete($request->user(), $secondOpinion, $d['opinion_text']);

        return redirect()->route('doctor.second-opinions.show', $secondOpinion)->with('status', 'Your opinion was recorded and the patient was notified.');
    }

    public function voice(Request $request): View
    {
        $doc = $request->user()->doctor;

        return view('patient-extras.doctor.voice', ['messages' => PatientMessage::query()->where('message_type', 'audio')->whereNull('audio_deleted_at')
            ->whereHas('appointment', fn ($a) => $a->where('doctor_id', $doc?->id)->where('clinic_id', $request->session()->get('auth.clinic_id')))->with('appointment.patient')->orderByDesc('id')->paginate(15)]);
    }

    private function mine(Request $request, SecondOpinionRequest $r): void
    {
        abort_unless($request->user()->doctor && (int) $request->user()->doctor->id === (int) $r->target_doctor_id, 403);
    }
}
