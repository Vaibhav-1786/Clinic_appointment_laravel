<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DoctorApplication;
use App\Services\Admin\ApplicationReviewService;
use App\Support\OnboardingFlash;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Admin doctor + clinic onboarding review (Phases 3 + 4). */
class ApplicationController extends Controller
{
    public function __construct(private readonly ApplicationReviewService $service) {}

    /** Documents that must all exist and be VERIFIED before an application can be approved (mirrors ApplicationReviewService::approve). */
    public const REQUIRED_DOCUMENTS = ['degree_certificate', 'medical_registration_certificate', 'identity_proof'];

    public function index(Request $request): View
    {
        $this->authorize('viewAny', DoctorApplication::class);
        $f = $request->validate([
            'status' => 'nullable|string|in:PENDING,UNDER_REVIEW,MORE_INFORMATION_REQUIRED,APPROVED,REJECTED',
            'type' => 'nullable|string|in:new,existing',
            'q' => 'nullable|string|max:100',
        ]);

        $applications = DoctorApplication::query()
            ->with('existingClinic:id,name')
            ->withCount([
                'doctorDocuments',
                'doctorDocuments as verified_documents_count' => fn ($q) => $q->where('status', 'VERIFIED'),
            ])
            ->when(! empty($f['status']), fn ($q) => $q->where('status', $f['status']))
            ->when(($f['type'] ?? null) === 'new', fn ($q) => $q->whereNull('existing_clinic_id'))
            ->when(($f['type'] ?? null) === 'existing', fn ($q) => $q->whereNotNull('existing_clinic_id'))
            ->when(! empty($f['q']), function ($q) use ($f) {
                $term = '%'.addcslashes($f['q'], '%_\\').'%';
                $q->where(fn ($w) => $w->where('full_name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('clinic_name', 'like', $term));
            })
            // Work that needs an admin decision comes first, then newest.
            ->orderByRaw("CASE status WHEN 'PENDING' THEN 0 WHEN 'UNDER_REVIEW' THEN 1 WHEN 'MORE_INFORMATION_REQUIRED' THEN 2 ELSE 3 END")
            ->orderByDesc('id')
            ->paginate(20)->withQueryString();

        $counts = DoctorApplication::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.applications.index', ['applications' => $applications, 'f' => $f, 'counts' => $counts]);
    }

    public function show(DoctorApplication $application): View
    {
        $this->authorize('view', $application);
        $application->load(['doctorDocuments', 'applicationTimelineEvents' => fn ($q) => $q->orderByDesc('created_at'), 'existingClinic', 'resultingClinic', 'resultingDoctor']);

        $docs = $application->doctorDocuments;
        $missing = array_values(array_diff(self::REQUIRED_DOCUMENTS, $docs->pluck('doc_type')->all()));
        $unverified = $docs->where('status', '!=', 'VERIFIED')->count();

        return view('admin.applications.show', [
            'application' => $application,
            'requiredDocuments' => self::REQUIRED_DOCUMENTS,
            'missingDocuments' => $missing,
            'unverifiedCount' => $unverified,
            'readyToApprove' => $missing === [] && $unverified === 0,
        ]);
    }

    public function startReview(Request $request, DoctorApplication $application): RedirectResponse
    {
        $this->authorize('review', $application);
        try {
            $this->service->startReview($application, $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('status', 'Marked under review.');
    }

    public function requestInfo(Request $request, DoctorApplication $application): RedirectResponse
    {
        $this->authorize('review', $application);
        $data = $request->validate(['note' => 'required|string|max:500']);
        try {
            $this->service->requestMoreInformation($application, $request->user(), $data['note']);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('status', 'More information requested.');
    }

    public function approve(Request $request, DoctorApplication $application): RedirectResponse
    {
        $this->authorize('review', $application);
        try {
            $result = $this->service->approve($application, $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        // Flash data carries only public IDs and the mail outcome - never a password or a token.
        return redirect()->route('admin.applications.show', $application)->with('status', 'Application approved. '.OnboardingFlash::message($result))->with('credentials', OnboardingFlash::ids($result['credentials']));
    }

    public function reject(Request $request, DoctorApplication $application): RedirectResponse
    {
        $this->authorize('review', $application);
        $data = $request->validate(['reason' => 'required|string|max:255']);
        try {
            $this->service->reject($application, $request->user(), $data['reason']);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('status', 'Application rejected.');
    }
}
