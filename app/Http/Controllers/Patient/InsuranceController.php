<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\InsuranceRequest;
use App\Models\FamilyMember;
use App\Models\InsuranceProfile;
use App\Services\Billing\InsuranceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Patients manage their own policies. Ownership comes from the logged-in patient, never from the request; other patients' ids are 403. */
class InsuranceController extends Controller
{
    use HandlesBookingErrors;

    public function __construct(private readonly InsuranceService $svc) {}

    public function index(Request $request): View
    {
        return view('billing.patient.insurance', ['profiles' => InsuranceProfile::query()->where('patient_id', $request->user()->patient->id)->orderByDesc('is_active')->orderByDesc('is_primary')->orderBy('id')->get()]);
    }

    public function create(Request $request): View
    {
        return view('billing.patient.insurance-form', ['profile' => new InsuranceProfile, 'family' => $this->family($request), 'types' => InsuranceService::TYPES]);
    }

    public function store(InsuranceRequest $request): RedirectResponse
    {
        $r = $this->attempt(fn () => $this->svc->create($request->user()->patient, $request->user(), $request->validated()), 'Insurance details saved.');

        return $request->session()->has('error') ? $r : redirect()->route('patient.insurance.index')->with('status', 'Insurance details saved.');
    }

    public function edit(Request $request, InsuranceProfile $profile): View
    {
        $this->authorize('manage', $profile);

        return view('billing.patient.insurance-form', ['profile' => $profile, 'family' => $this->family($request), 'types' => InsuranceService::TYPES]);
    }

    public function update(InsuranceRequest $request, InsuranceProfile $profile): RedirectResponse
    {
        $this->authorize('manage', $profile);
        $r = $this->attempt(fn () => $this->svc->update($profile, $request->user(), $request->validated()), 'Insurance details updated.');

        return $request->session()->has('error') ? $r : redirect()->route('patient.insurance.index')->with('status', 'Insurance details updated.');
    }

    public function primary(Request $request, InsuranceProfile $profile): RedirectResponse
    {
        $this->authorize('manage', $profile);

        return $this->attempt(fn () => $this->svc->setPrimary($profile, $request->user()), 'Primary policy updated.');
    }

    public function destroy(Request $request, InsuranceProfile $profile): RedirectResponse
    {
        $this->authorize('manage', $profile);
        $out = null;
        $this->attempt(function () use ($profile, $request, &$out) {
            $out = $this->svc->remove($profile, $request->user());
        }, '');

        return back()->with('status', $out === 'deactivated' ? 'This policy is attached to an invoice, so it was deactivated instead of deleted.' : 'Policy removed.');
    }

    private function family(Request $request)
    {
        return FamilyMember::query()->where('patient_id', $request->user()->patient->id)->where('is_active', 1)->orderBy('full_name')->get(['id', 'full_name']);
    }
}
