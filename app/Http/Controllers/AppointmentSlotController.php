<?php

namespace App\Http\Controllers;

use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\User;
use App\Services\Appointments\ReceptionistScope;
use App\Services\Appointments\SlotService;
use App\Services\Clinics\DoctorFeeService;
use App\Services\Patients\PatientLocationScope;
use App\Support\ActorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** JSON look-ups used by the booking forms (slots, doctors, clinics). Session-authenticated, CSRF-safe GETs. */
class AppointmentSlotController extends Controller
{
    public function __construct(private readonly SlotService $slots, private readonly ReceptionistScope $scope, private readonly PatientLocationScope $location) {}

    public function slots(Request $request): JsonResponse
    {
        $d = $request->validate(['doctor_id' => ['required', 'integer'], 'clinic_id' => ['required', 'integer'], 'date' => ['required', 'date_format:Y-m-d']]);
        $this->authorizeClinicDoctor($request, (int) $d['clinic_id'], (int) $d['doctor_id']);

        return response()->json([
            'date' => $d['date'],
            'duration_minutes' => $this->slots->duration((int) $d['doctor_id']),
            'slots' => $this->slots->slots((int) $d['doctor_id'], (int) $d['clinic_id'], $d['date']),
        ]);
    }

    public function doctors(Request $request): JsonResponse
    {
        $d = $request->validate(['clinic_id' => ['required', 'integer'], 'q' => ['nullable', 'string', 'max:100']]);
        $ctx = ActorContext::from($request);
        $clinicId = (int) $d['clinic_id'];
        $this->guardClinic($ctx, $clinicId);

        $q = Doctor::query()->where('is_active', 1)->where('verification_status', 'APPROVED')
            ->whereIn('id', \App\Models\ClinicDoctor::query()->where('clinic_id', $clinicId)->where('status', 'active')->select('doctor_id'));
        if ($ctx->role === User::ROLE_RECEPTIONIST) {
            $allowed = $this->scope->allowedDoctorIds($ctx->desk());
            if ($allowed !== null) {
                $q->whereIn('id', $allowed);
            }
        }
        if ($ctx->role === User::ROLE_DOCTOR) {
            $q->whereKey($ctx->profileId);
        }
        if (! empty($d['q'])) {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $d['q']).'%';
            $q->where(fn ($w) => $w->where('full_name', 'like', $term)->orWhere('specialization', 'like', $term));
        }

        // The fee comes from the one authoritative source (DoctorFeeService) for exactly this doctor at exactly this clinic.
        return response()->json($q->orderBy('full_name')->limit(50)->get(['id', 'full_name', 'specialization', 'department', 'consultation_fee'])
            ->map(fn (Doctor $d) => [
                'id' => $d->id, 'full_name' => $d->full_name, 'specialization' => $d->specialization, 'department' => $d->department,
                'fee' => DoctorFeeService::usable($d->getRawOriginal('consultation_fee')),
                'fee_label' => DoctorFeeService::label($d->getRawOriginal('consultation_fee')),
            ])->values());
    }

    public function clinics(Request $request): JsonResponse
    {
        $d = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $q = Clinic::query()->where('status', 'active')->where('approval_status', 'APPROVED');
        $ctx = ActorContext::from($request);
        if ($ctx->role === User::ROLE_PATIENT) {
            // Patients only ever get clinics of their own saved city (server-side; a city_id in the query string is ignored).
            $patient = $request->user()->patient;
            $cityId = $this->location->cityId($patient);
            if ($cityId === null) {
                return response()->json(['message' => PatientLocationScope::MESSAGE_NO_CITY], 422);
            }
            $q->where('city_id', $cityId);
        }
        if (! empty($d['q'])) {
            $q->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $d['q']).'%');
        }

        return response()->json($q->orderBy('name')->limit(30)->get(['id', 'name']));   // never expose clinic_code: it is a staff login credential
    }

    private function authorizeClinicDoctor(Request $request, int $clinicId, int $doctorId): void
    {
        $ctx = ActorContext::from($request);
        $this->guardClinic($ctx, $clinicId);
        if ($ctx->role === User::ROLE_DOCTOR) {
            abort_unless($ctx->profileId === $doctorId, 403);
        }
        if ($ctx->role === User::ROLE_RECEPTIONIST) {
            abort_unless($this->scope->canManageDoctor($ctx->desk(), $clinicId, $doctorId), 403);
        }
    }

    /** Staff may only look at their own clinic; patients only at bookable clinics of their own city. */
    private function guardClinic(ActorContext $ctx, int $clinicId): void
    {
        if (in_array($ctx->role, [User::ROLE_DOCTOR, User::ROLE_RECEPTIONIST], true)) {
            abort_unless($ctx->clinicId === $clinicId, 403);
        } elseif ($ctx->role === User::ROLE_PATIENT) {
            $patient = request()->user()->patient;
            abort_if(! $this->location->hasCity($patient), 422, PatientLocationScope::MESSAGE_NO_CITY);
            abort_unless($this->location->clinicAllowed($patient, $clinicId), 403);   // another city / inactive / unapproved clinic
        } else {
            abort(403);
        }
    }
}
