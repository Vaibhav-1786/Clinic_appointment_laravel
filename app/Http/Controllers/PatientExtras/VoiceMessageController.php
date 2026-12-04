<?php

namespace App\Http\Controllers\PatientExtras;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\PatientMessage;
use App\Services\PatientExtras\VoiceMessageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Patient side (list, upload, delete) and the shared authorised stream used by the patient and the appointment's doctor. */
class VoiceMessageController extends Controller
{
    public function __construct(private readonly VoiceMessageService $svc) {}

    public function index(Request $request): View
    {
        $p = $request->user()->patient;

        return view('patient-extras.voice.index', [
            'messages' => PatientMessage::query()->where('message_type', 'audio')->where('sender_role', 'patient')->whereHas('appointment', fn ($a) => $a->where('patient_id', $p->id))->with('appointment.doctor')->orderByDesc('id')->paginate(15),
            'appointments' => Appointment::query()->where('patient_id', $p->id)->whereNotIn('status', ['CANCELLED', 'REJECTED'])->with('doctor')->orderByDesc('appointment_date')->limit(30)->get(),
            'maxMb' => intdiv((int) config('clinicconnect.patient_extras.voice_max_bytes'), 1048576), 'maxSeconds' => config('clinicconnect.patient_extras.voice_max_seconds'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(['appointment_id' => ['required', 'integer'], 'audio' => ['required', 'file'], 'duration' => ['required', 'integer', 'min:1', 'max:3600']]);
        $appt = Appointment::query()->where('patient_id', $request->user()->patient->id)->findOrFail($d['appointment_id']);     // not yours => 404
        $this->svc->store($request->user(), $appt, $request->file('audio'), (int) $d['duration']);

        return redirect()->route('patient.voice.index')->with('status', 'Voice message saved privately.');
    }

    public function stream(Request $request, PatientMessage $message): StreamedResponse
    {
        return $this->svc->stream($request->user(), $message);
    }

    public function destroy(Request $request, PatientMessage $message): RedirectResponse
    {
        $this->svc->delete($request->user(), $message);

        return back()->with('status', 'Voice message deleted.');
    }
}
