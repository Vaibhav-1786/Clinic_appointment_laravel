<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreDoctorOnboardingRequest;
use App\Models\Clinic;
use App\Models\DoctorApplication;
use App\Models\State;
use App\Services\Admin\DoctorOnboardingService;
use App\Support\OnboardingFlash;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Admin adds a verified doctor (+ new or existing clinic/hospital) in one form; IDs and password are generated. */
class DoctorOnboardingController extends Controller
{
    public function __construct(private readonly DoctorOnboardingService $service) {}

    public function create(): View
    {
        $this->authorize('viewAny', DoctorApplication::class);

        return view('admin.doctors.create', ['states' => State::query()->orderBy('name')->get(['id', 'name'])]);
    }

    /** Approved clinics/hospitals of one city, for the "existing clinic" picker. */
    public function clinics(Request $request): JsonResponse
    {
        $this->authorize('viewAny', DoctorApplication::class);
        $cityId = $request->validate(['city_id' => 'required|integer'])['city_id'];

        return response()->json(Clinic::query()->where('status', 'active')->where('approval_status', 'APPROVED')
            ->where('city_id', $cityId)->orderBy('name')->get(['id', 'name', 'address']));
    }

    public function store(StoreDoctorOnboardingRequest $request): RedirectResponse
    {
        $this->authorize('review', new DoctorApplication);

        $files = [];
        foreach (['degree_certificate', 'medical_registration_certificate', 'identity_proof', 'additional_certificate', 'profile_photo'] as $type) {
            if ($request->hasFile($type)) {
                $files[$type] = $request->file($type);
            }
        }

        try {
            $result = $this->service->onboard($request->user(), $request->validated(), $files);
        } catch (ValidationException $e) {
            return back()->withInput($request->except(['degree_certificate', 'medical_registration_certificate', 'identity_proof', 'additional_certificate', 'profile_photo']))->withErrors($e->errors());
        }

        return redirect()->route('admin.applications.show', $result['application'])
            ->with('status', 'Doctor verified and added. '.OnboardingFlash::message($result))
            ->with('credentials', OnboardingFlash::ids($result['credentials']));
    }
}
