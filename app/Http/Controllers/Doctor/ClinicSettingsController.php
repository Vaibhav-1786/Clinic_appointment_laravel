<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\ClinicDoctor;
use App\Models\Receptionist;
use App\Services\Clinics\ClinicWorkflow;
use App\Support\ActorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Doctor Dashboard -> Settings: "Does your clinic require a receptionist?" (clinic-level, YES / NO).
 * The clinic is the doctor's SERVER-SIDE session clinic and the doctor must be an active member of it; no clinic id is accepted from the form.
 */
class ClinicSettingsController extends Controller
{
    public function __construct(private readonly ClinicWorkflow $workflow) {}

    public function show(Request $request): View
    {
        $ctx = ActorContext::from($request);
        $clinic = $this->clinic($ctx);

        return view('doctor.settings', [
            'clinic' => $clinic,
            'requires' => $clinic ? $this->workflow->requiresReceptionist((int) $clinic->id) : true,
            'receptionistCount' => $clinic ? Receptionist::query()->where('clinic_id', $clinic->id)->count() : 0,
            'doctorCount' => $clinic ? ClinicDoctor::query()->where('clinic_id', $clinic->id)->where('status', 'active')->count() : 0,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $ctx = ActorContext::from($request);
        $clinic = $this->clinic($ctx);
        abort_if($clinic === null, 403);
        $data = $request->validate(['requires_receptionist' => ['required', 'in:yes,no']]);

        $changed = $this->workflow->setRequiresReceptionist($clinic, $data['requires_receptionist'] === 'yes', $ctx->user, (int) $ctx->profileId);

        return redirect()->route('doctor.settings.show')->with('status', $changed
            ? ($data['requires_receptionist'] === 'yes' ? __('clinic.saved_yes') : __('clinic.saved_no'))
            : __('clinic.saved_nochange'));
    }

    private function clinic(ActorContext $ctx): ?Clinic
    {
        if ($ctx->profileId === null || $ctx->clinicId === null || ! $this->workflow->doctorBelongs((int) $ctx->profileId, (int) $ctx->clinicId)) {
            return null;
        }

        return Clinic::query()->find($ctx->clinicId);
    }
}
