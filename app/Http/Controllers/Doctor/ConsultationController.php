<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ConsultationNote;
use App\Models\DoctorNoteTemplate;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Prescription;
use App\Http\Requests\Clinical\ConsultationNoteRequest;
use App\Http\Requests\Clinical\FinalizePrescriptionRequest;
use App\Services\Appointments\BookingException;
use App\Services\Appointments\BookingService;
use App\Services\Appointments\ClinicTime;
use App\Services\AuditLogger;
use App\Services\Clinical\ClinicalException;
use App\Services\Clinical\ClinicalRules;
use App\Services\Clinical\ConsultationNoteService;
use App\Services\Clinical\PrescriptionService;
use App\Support\ActorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The integrated consultation screen: vitals -> diagnosis -> prescription (with interaction check) -> note, for ONE appointment. */
class ConsultationController extends Controller
{
    public function __construct(private readonly PrescriptionService $prescriptions, private readonly ConsultationNoteService $notes, private readonly AuditLogger $audit) {}

    public function show(Request $request, Appointment $appointment, BookingService $booking): View
    {
        $this->authorize('clinical', $appointment);
        $doctor = $request->user()->doctor;

        // Opening Consult starts the visit: a confirmed / checked-in appointment of today (or earlier) goes straight to IN_CONSULTATION
        // through the normal status path (history + OPD queue), so the doctor never has to click "Mark checked in" / "Mark in consultation".
        // Future-dated appointments stay read-only, as before.
        if (in_array($appointment->status, ['CONFIRMED', 'CHECKED_IN'], true) && $appointment->appointment_date->toDateString() <= ClinicTime::today()->toDateString()) {
            try {
                foreach (['CHECKED_IN', 'IN_CONSULTATION'] as $step) {
                    if ($appointment->status === 'CONFIRMED' && $step === 'CHECKED_IN' || $appointment->status === 'CHECKED_IN' && $step === 'IN_CONSULTATION') {
                        $appointment = $booking->changeStatus($appointment, $step, $request->user());
                    }
                }
            } catch (BookingException) {
                $appointment->refresh();   // keep the page readable; the usual "not checked in" notice explains it
            }
        }
        $appointment->load(['patient', 'familyMember:id,full_name,dob,gender,blood_group,allergies', 'clinic:id,name', 'doctor:id,full_name']);

        $note = ConsultationNote::query()->with('addenda.doctor:id,full_name')->where('appointment_id', $appointment->id)->first();
        $templates = DoctorNoteTemplate::query()->where('doctor_id', $doctor->id)->orderBy('title')->get(['id', 'title', 'chief_complaint', 'examination', 'assessment', 'plan', 'follow_up']);
        $prefill = null;
        if ($request->filled('template') && (! $note || $note->status === ConsultationNote::STATUS_DRAFT)) {
            $prefill = $templates->firstWhere('id', (int) $request->query('template'));   // only the doctor's OWN templates are ever found
        }

        $draft = Prescription::query()->with('prescriptionItems')->where('appointment_id', $appointment->id)->where('doctor_id', $doctor->id)->where('status', Prescription::STATUS_DRAFT)->first();
        $issued = Prescription::query()->with('prescriptionItems')->where('appointment_id', $appointment->id)->where('doctor_id', $doctor->id)->whereIn('status', ['finalized', 'cancelled'])->orderByDesc('id')->get();

        $this->audit->log($request->user()->id, 'doctor', 'PATIENT_RECORD_VIEWED', "patient_id={$appointment->patient_id} via=consultation");

        return view('doctor.consultation.show', [
            'a' => $appointment, 'patient' => $appointment->patient, 'editable' => ClinicalRules::editable($appointment),
            'vitalsOpen' => ClinicalRules::vitalsOpen($appointment),
            'vitalsHere' => $appointment->vitals()->orderByDesc('recorded_at')->orderByDesc('id')->get(),
            'lastVitals' => $appointment->patient->vitals()->where('family_member_id', $appointment->family_member_id)   // M6c: the SAME person only (NULL = account holder)
                ->where(fn ($q) => $q->whereNull('appointment_id')->orWhere('appointment_id', '!=', $appointment->id))->orderByDesc('recorded_at')->first(),
            'subject' => $appointment->familyMember ?? $appointment->patient,
            'checklist' => \App\Models\CareChecklistItem::query()->with('events')->where('appointment_id', $appointment->id)->orderBy('id')->get(),
            'pvn' => \App\Models\PatientVisibleNote::query()->with('events')->where('appointment_id', $appointment->id)->where('doctor_id', $doctor->id)->first(),
            'diagnoses' => $appointment->diagnoses()->orderByDesc('is_primary')->orderBy('id')->get(),
            'draft' => $draft, 'report' => $draft ? $this->prescriptions->check($draft) : null,
            'issued' => $issued, 'integrity' => $issued->mapWithKeys(fn ($p) => [$p->id => $this->prescriptions->verifyIntegrity($p)]),
            'note' => $note, 'noteIntegrity' => $note ? $this->notes->verifyIntegrity($note) : null,
            'templates' => $templates, 'prefill' => $prefill,
        ]);
    }

    /**
     * MARK AS COMPLETE, the one final action of the consultation page. Everything happens in ONE transaction that takes the same
     * doctor/day guard lock as every other status change, so a double click or a second tab cannot complete the visit twice:
     * check required information -> save the pending note draft -> finalize the draft prescription (existing workflow, incl. the
     * interaction acknowledgement) -> CHECKED_IN -> IN_CONSULTATION -> COMPLETED through BookingService (history, OPD queue sync).
     * Any failure rolls everything back and the doctor's input is kept in the form.
     */
    public function complete(Request $request, Appointment $appointment, BookingService $booking): RedirectResponse
    {
        $this->authorize('clinical', $appointment);
        $user = $request->user();
        $doctor = $user->doctor;
        $data = $request->validate((new ConsultationNoteRequest)->rules() + (new FinalizePrescriptionRequest)->rules());
        $submitted = $request->hasAny(ConsultationNoteService::FIELDS);   // the page always posts the note fields; a bare request falls back to the saved draft

        try {
            $booking->locked((int) $appointment->doctor_id, [$appointment->appointment_date->toDateString()], function () use ($appointment, $doctor, $user, $data, $submitted, $booking) {
                $a = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
                if ((int) $a->doctor_id !== (int) $doctor->id) {
                    throw new ClinicalException('This is not your appointment.', ClinicalException::FORBIDDEN);
                }
                if ($a->status === 'COMPLETED') {
                    throw new ClinicalException('This consultation is already completed.', ClinicalException::CONFLICT);
                }
                if (! ClinicalRules::editable($a)) {
                    throw new ClinicalException('A consultation can only be completed while the patient is checked in or in consultation.', ClinicalException::CONFLICT);
                }

                // ---- required information (all problems are reported together) ----
                $note = ConsultationNote::query()->where('appointment_id', $a->id)->lockForUpdate()->first();
                $signed = $note?->status === ConsultationNote::STATUS_SIGNED;
                $missing = [];   // diagnosis and note are optional; only a prescription draft is checked
                $draft = Prescription::query()->where('appointment_id', $a->id)->where('doctor_id', $doctor->id)->where('status', Prescription::STATUS_DRAFT)->lockForUpdate()->first();
                if ($draft && ! $draft->prescriptionItems()->exists()) {
                    $missing[] = 'The prescription draft has no medicines. Add a medicine or discard the draft.';
                } elseif ($draft && $this->prescriptions->check($draft)->requiresAcknowledgement()
                    && (empty($data['acknowledge']) || mb_strlen(trim((string) ($data['ack_reason'] ?? ''))) < 10)) {
                    $missing[] = 'The prescription has warnings: tick the confirmation and give a reason of at least 10 characters.';
                }
                if ($missing !== []) {
                    throw ValidationException::withMessages(['complete' => $missing]);
                }

                // ---- save pending work, finalize the prescription, complete ----
                if ($submitted && ! $signed) {
                    $this->notes->saveDraft($a, $doctor, $user, $data, isset($data['template_id']) ? (int) $data['template_id'] : null);
                }
                if ($draft) {
                    $this->prescriptions->finalize($draft, $doctor, $user, ! empty($data['acknowledge']), $data['ack_reason'] ?? null);
                }
                if ($a->status === 'CHECKED_IN') {
                    $a = $booking->changeStatus($a, 'IN_CONSULTATION', $user);
                }
                $a = $booking->changeStatus($a, 'COMPLETED', $user);
                $this->audit->log($user->id, $user->role, 'CONSULTATION_COMPLETED', "appointment_id={$a->id}", $a->clinic_id);
            });
        } catch (BookingException $e) {   // includes ClinicalException: a message that is safe to show
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('doctor.appointments.index')->with('status', 'Consultation completed.');
    }

    /** Typeahead for the medicine field (catalogue only; free-text names are still accepted by the form). */
    public function medicineSearch(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = '%'.addcslashes($q, '%_\\').'%';

        return response()->json(Medicine::query()->where('is_active', true)->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('generic_name', 'like', $like))
            ->orderBy('name')->limit(10)->get(['id', 'name', 'generic_name', 'strength', 'dosage_form']));
    }

    /**
     * What this doctor may see of ONE PERSON's history (M6c): allergies + vitals of that person, and ONLY the doctor's own diagnoses, prescriptions and notes for them.
     * The "person" is the account holder by default or a family member (`?member=`); a family member's records never appear under the account holder, or vice versa.
     * A doctor can open a person only if they have treated THAT person.
     */
    public function patientHistory(Request $request, Patient $patient): View|\Illuminate\Http\RedirectResponse
    {
        $this->authorize('viewClinical', $patient);
        $doctor = $request->user()->doctor;

        $treatedMemberIds = \App\Models\Appointment::query()->where('patient_id', $patient->id)->where('doctor_id', $doctor->id)->whereNotNull('family_member_id')->distinct()->pluck('family_member_id')->map(fn ($i) => (int) $i)->all();
        $treatedSelf = \App\Models\Appointment::query()->where('patient_id', $patient->id)->where('doctor_id', $doctor->id)->whereNull('family_member_id')->exists();

        $memberId = $request->query('member');
        if ($memberId === null || $memberId === '') {
            if (! $treatedSelf && $treatedMemberIds !== []) {
                return redirect()->route('doctor.patients.history', [$patient, 'member' => $treatedMemberIds[0]]);
            }
            abort_unless($treatedSelf, 403);
            $memberId = null;
            $subject = $patient;
        } else {
            abort_unless(ctype_digit((string) $memberId) && in_array((int) $memberId, $treatedMemberIds, true), 403);
            $memberId = (int) $memberId;
            $subject = \App\Models\FamilyMember::query()->where('patient_id', $patient->id)->findOrFail($memberId);
        }
        $this->audit->log($request->user()->id, 'doctor', 'PATIENT_HISTORY_VIEWED', "patient_id={$patient->id}".($memberId ? " family_member_id={$memberId}" : ''));

        return view('doctor.patient-history', [
            'patient' => $patient, 'subject' => $subject, 'memberId' => $memberId,
            'otherSubjects' => \App\Models\FamilyMember::query()->where('patient_id', $patient->id)->whereIn('id', $treatedMemberIds)->get(['id', 'full_name']),
            'canSeeSelf' => $treatedSelf,
            'vitals' => $patient->vitals()->where('family_member_id', $memberId)->orderByDesc('recorded_at')->limit(30)->get(),
            'diagnoses' => \App\Models\Diagnosis::query()->where('patient_id', $patient->id)->where('family_member_id', $memberId)->where('doctor_id', $doctor->id)->with('appointment:id,appointment_date,booking_code')->orderByDesc('id')->limit(50)->get(),
            'prescriptions' => Prescription::query()->with('prescriptionItems')->where('patient_id', $patient->id)->where('family_member_id', $memberId)->where('doctor_id', $doctor->id)->where('status', '!=', 'draft')->orderByDesc('id')->limit(30)->get(),
            'notes' => ConsultationNote::query()->where('patient_id', $patient->id)->where('family_member_id', $memberId)->where('doctor_id', $doctor->id)->with('appointment:id,appointment_date,booking_code')->orderByDesc('id')->limit(30)->get(),
        ]);
    }
}
