<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\AddendumRequest;
use App\Http\Requests\Clinical\ConsultationNoteRequest;
use App\Http\Requests\Clinical\NoteTemplateRequest;
use App\Models\Appointment;
use App\Models\ConsultationNote;
use App\Models\DoctorNoteTemplate;
use App\Services\Clinical\ConsultationNoteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ConsultationNoteController extends Controller
{
    use HandlesBookingErrors;

    public function __construct(private readonly ConsultationNoteService $service) {}

    public function save(ConsultationNoteRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('clinical', $appointment);
        $v = $request->validated();

        return $this->attempt(fn () => $this->service->saveDraft($appointment, $request->user()->doctor, $request->user(), $v, isset($v['template_id']) ? (int) $v['template_id'] : null), 'Note saved as draft.')->withFragment('note');
    }

    public function sign(Request $request, ConsultationNote $note): RedirectResponse
    {
        $this->authorize('manage', $note);

        return $this->attempt(fn () => $this->service->sign($note, $request->user()->doctor, $request->user()), 'Note signed. It can no longer be edited; add an addendum for corrections.')->withFragment('note');
    }

    public function addendum(AddendumRequest $request, ConsultationNote $note): RedirectResponse
    {
        $this->authorize('manage', $note);

        return $this->attempt(fn () => $this->service->addAddendum($note, $request->user()->doctor, $request->user(), $request->validated('body')), 'Addendum added.')->withFragment('note');
    }

    public function storeTemplate(NoteTemplateRequest $request): RedirectResponse
    {
        $doctor = $request->user()->doctor;
        $t = new DoctorNoteTemplate($request->validated());
        $t->doctor_id = $doctor->id;                           // ownership is never taken from input
        $t->clinic_id = $request->session()->get('auth.clinic_id');
        $t->save();

        return back()->with('status', 'Template saved.')->withFragment('note');
    }

    public function destroyTemplate(Request $request, DoctorNoteTemplate $template): RedirectResponse
    {
        abort_unless((int) $template->doctor_id === (int) $request->user()->doctor?->id, 403);
        $template->delete();

        return back()->with('status', 'Template deleted.')->withFragment('note');
    }
}
