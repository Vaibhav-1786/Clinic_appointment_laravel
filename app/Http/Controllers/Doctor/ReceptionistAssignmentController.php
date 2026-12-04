<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\StoreReceptionistRequest;
use App\Models\ClinicDoctor;
use App\Models\Receptionist;
use App\Models\ReceptionistDoctorAccess;
use App\Services\Appointments\ReceptionistScope;
use App\Services\AuditLogger;
use App\Services\Doctor\ReceptionistProvisioningService;
use Illuminate\Support\Facades\DB;
use App\Support\ActorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * A doctor links receptionists of their CURRENT clinic to their own profile.
 *
 * Scope rules (matching ReceptionistScope):
 *  - the clinic and the doctor id always come from the server-side session, never from the request;
 *  - the doctor must be an active member of that clinic;
 *  - only active receptionists of that same clinic can be linked;
 *  - assigning an ALL / DEPARTMENT receptionist converts them to SPECIFIC, first linking the doctors
 *    they already cover so no existing access is lost.
 */
class ReceptionistAssignmentController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly ReceptionistScope $scope, private readonly ReceptionistProvisioningService $provisioning) {}

    public function index(Request $request): View
    {
        $ctx = ActorContext::from($request);
        $clinicId = $this->activeClinicId($ctx);

        $receptionists = $clinicId === null ? collect() : Receptionist::query()
            ->with('user:id,is_active,password_changed_at')->where('clinic_id', $clinicId)->where('is_active', true)
            ->orderBy('full_name')->get();

        $assigned = $clinicId === null ? [] : ReceptionistDoctorAccess::query()
            ->where('doctor_id', $ctx->profileId)->pluck('receptionist_id')->map(fn ($v) => (int) $v)->all();

        return view('doctor.receptionists.index', [
            'clinicId' => $clinicId,
            'clinic' => $clinicId === null ? null : \App\Models\Clinic::query()->find($clinicId, ['id', 'name', 'clinic_code']),
            'receptionists' => $receptionists,
            'assigned' => $assigned,
        ]);
    }

    /** Create a brand-new receptionist login for the doctor's own clinic/hospital. */
    public function store(StoreReceptionistRequest $request): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        $clinicId = $this->activeClinicId($ctx);
        abort_if($clinicId === null, 403);

        try {
            $result = $this->provisioning->create($ctx->user, (int) $ctx->profileId, $clinicId, $request->validated());
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        // Flash data carries only public IDs and the mail outcome - never a password or a token.
        $sent = ($result['onboarding_email']['status'] ?? '') === 'sent';

        return redirect()->route('doctor.receptionists.index')
            ->with('status', 'Receptionist '.$result['receptionist']->full_name.' added. '.__($sent ? 'onboarding.sent_note' : 'onboarding.failed_note', ['email' => $result['credentials']['email']]))
            ->with('credentials', collect($result['credentials'])->except('email')->all());
    }

    public function assign(Request $request, Receptionist $receptionist): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        $clinicId = $this->activeClinicId($ctx);
        $this->assertAssignable($receptionist, $clinicId);

        $created = DB::transaction(function () use ($receptionist, $ctx, $clinicId) {
            // Switching an ALL / DEPARTMENT receptionist to SPECIFIC must not silently remove the
            // doctors they cover today, so those doctors are linked first.
            if ($receptionist->access_type !== 'SPECIFIC') {
                $covered = $this->scope->allowedDoctorIds($receptionist);
                $doctorIds = $covered === null
                    ? ClinicDoctor::query()->where('clinic_id', $clinicId)->where('status', 'active')->pluck('doctor_id')->map(fn ($v) => (int) $v)->all()
                    : ClinicDoctor::query()->where('clinic_id', $clinicId)->where('status', 'active')->whereIn('doctor_id', $covered)->pluck('doctor_id')->map(fn ($v) => (int) $v)->all();
                foreach ($doctorIds as $doctorId) {
                    ReceptionistDoctorAccess::query()->firstOrCreate(['receptionist_id' => $receptionist->id, 'doctor_id' => $doctorId]);
                }
                $receptionist->forceFill(['access_type' => 'SPECIFIC'])->save();
                $this->audit->log($ctx->user->id, 'doctor', 'RECEPTIONIST_ACCESS_TYPE_CHANGED', "Receptionist #{$receptionist->id} switched to specific-doctor access", $clinicId);
            }

            return ReceptionistDoctorAccess::query()->firstOrCreate(['receptionist_id' => $receptionist->id, 'doctor_id' => $ctx->profileId])->wasRecentlyCreated;
        });
        if ($created) {
            $this->audit->log($ctx->user->id, 'doctor', 'RECEPTIONIST_DOCTOR_ACCESS_GRANTED', "Receptionist #{$receptionist->id} linked to doctor #{$ctx->profileId}", $clinicId);
        }

        return back()->with('status', $receptionist->full_name.' can now manage your appointments.');
    }

    public function revoke(Request $request, Receptionist $receptionist): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        $clinicId = $this->activeClinicId($ctx);
        $this->assertAssignable($receptionist, $clinicId);

        $removed = ReceptionistDoctorAccess::query()->where('receptionist_id', $receptionist->id)->where('doctor_id', $ctx->profileId)->delete();
        if ($removed > 0) {
            $this->audit->log($ctx->user->id, 'doctor', 'RECEPTIONIST_DOCTOR_ACCESS_REVOKED', "Receptionist #{$receptionist->id} unlinked from doctor #{$ctx->profileId}", $clinicId);
        }

        return back()->with('status', $receptionist->full_name.' no longer manages your appointments.');
    }

    /** The doctor's current clinic, only if they are an active member of it. */
    private function activeClinicId(ActorContext $ctx): ?int
    {
        if ($ctx->profileId === null || $ctx->clinicId === null) {
            return null;
        }

        return ClinicDoctor::query()->where('clinic_id', $ctx->clinicId)->where('doctor_id', $ctx->profileId)->where('status', 'active')->exists()
            ? $ctx->clinicId : null;
    }

    private function assertAssignable(Receptionist $receptionist, ?int $clinicId): void
    {
        abort_if($clinicId === null || (int) $receptionist->clinic_id !== $clinicId || ! $receptionist->is_active, 404);
    }
}
