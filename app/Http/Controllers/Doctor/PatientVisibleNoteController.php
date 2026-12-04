<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\PatientVisibleNote;
use App\Services\Clinical\PatientVisibleNoteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PatientVisibleNoteController extends Controller
{
    use HandlesBookingErrors;

    public function __construct(private readonly PatientVisibleNoteService $service) {}

    public function save(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('clinical', $appointment);
        $v = $request->validate(['title' => ['required', 'string', 'max:150'], 'body' => ['required', 'string', 'max:5000']]);

        return $this->attempt(fn () => $this->service->saveDraft($appointment, $request->user()->doctor, $request->user(), $v['title'], $v['body']), 'Patient-visible note saved. The patient cannot see it until you approve and publish it.')->withFragment('patient-note');
    }

    public function publish(Request $request, PatientVisibleNote $note): RedirectResponse
    {
        $this->authorize('manage', $note);
        $request->validate(['approve' => ['nullable', 'boolean']]);

        return $this->attempt(fn () => $this->service->publish($note, $request->user()->doctor, $request->user(), $request->boolean('approve')), 'Published. The patient can now read this text.')->withFragment('patient-note');
    }

    public function withdraw(Request $request, PatientVisibleNote $note): RedirectResponse
    {
        $this->authorize('manage', $note);
        $v = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:250']]);

        return $this->attempt(fn () => $this->service->withdraw($note, $request->user()->doctor, $request->user(), $v['reason']), 'Withdrawn. The patient can no longer read this note.')->withFragment('patient-note');
    }
}
