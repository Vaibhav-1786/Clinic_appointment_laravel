<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\PatientVisibleNote;
use App\Services\Clinical\PatientVisibleNoteService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The patient reads ONLY published, doctor-approved text — and only the published copy, never the doctor's working copy or any internal note. */
class VisitNotesController extends Controller
{
    public function __construct(private readonly PatientVisibleNoteService $service) {}

    public function index(Request $request): View
    {
        $patient = $request->user()->patient;
        abort_unless($patient, 403);
        $notes = PatientVisibleNote::query()
            ->select('id', 'appointment_id', 'doctor_id', 'family_member_id', 'published_title', 'published_at', 'published_version')   // no working-copy columns are even loaded
            ->with(['doctor:id,full_name', 'familyMember:id,full_name', 'appointment:id,appointment_date'])
            ->where('patient_id', $patient->id)->where('status', PatientVisibleNote::PUBLISHED)->orderByDesc('published_at')->paginate(20);

        return view('patient.visit-notes.index', ['notes' => $notes]);
    }

    public function show(Request $request, PatientVisibleNote $note): View
    {
        $this->authorize('view', $note);
        $this->service->recordView($note, $request->user());

        return view('patient.visit-notes.show', ['note' => $note->load('doctor:id,full_name', 'familyMember:id,full_name', 'appointment:id,appointment_date')]);
    }
}
