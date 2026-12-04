<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ConsultationNote;
use App\Models\DoctorNoteTemplate;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Prescription;
use App\Services\AuditLogger;
use App\Services\Clinical\ClinicalRules;
use App\Services\Clinical\ConsultationNoteService;
use App\Services\Clinical\PrescriptionService;
use App\Support\ActorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The integrated consultation screen: vitals -> diagnosis -> prescription (with interaction check) -> note, for ONE appointment. */
class ConsultationController extends Controller
{
    public function __construct(private readonly PrescriptionService $prescriptions, private readonly ConsultationNoteService $notes, private readonly AuditLogger $audit) {}

    public function show(Request $request, Appointment $appointment): View
    {
        $this->authorize('clinical', $appointment);
        $doctor = $request->user()->doctor;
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
