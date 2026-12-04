<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DoctorApplication;
use App\Models\DoctorDocument;
use App\Services\Admin\DocumentVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Document upload, verification and secure download (Phases 5 + 6). */
class DocumentController extends Controller
{
    public function __construct(private readonly DocumentVerificationService $service) {}

    public function index(Request $request): View
    {
        // Listing is restricted to admins by the `role:admin` route-group middleware; per-row authorization still applies on show/verify/download.
        $f = $request->validate(['status' => 'nullable|in:PENDING,VERIFIED,REJECTED,EXPIRED', 'expiring' => 'nullable|boolean']);

        $docs = DoctorDocument::query()
            ->when(! empty($f['status']), fn ($q) => $q->where('status', $f['status']))
            ->when(! empty($f['expiring']), fn ($q) => $q->whereNotNull('expiry_date')->where('expiry_date', '<=', now()->addDays(30)))
            ->orderByDesc('id')->paginate(25)->withQueryString();

        return view('admin.documents.index', ['docs' => $docs, 'f' => $f]);
    }

    public function show(DoctorDocument $document): View
    {
        $this->authorize('view', $document);

        return view('admin.documents.show', ['document' => $document]);
    }

    public function upload(Request $request, DoctorApplication $application): RedirectResponse
    {
        $this->authorize('review', $application);
        $data = $request->validate([
            'file' => 'required|file|max:10240',
            'doc_type' => 'required|in:degree_certificate,medical_registration_certificate,identity_proof,additional_certificate,profile_photo',
            'issue_date' => 'nullable|date',
            'expiry_date' => 'nullable|date|after:issue_date',
            'replaces_document_id' => 'nullable|exists:doctor_documents,id',
        ]);

        $replaces = isset($data['replaces_document_id']) ? DoctorDocument::find($data['replaces_document_id']) : null;

        try {
            $this->service->upload($application, $request->file('file'), $data['doc_type'], $request->user(), $data['issue_date'] ?? null, $data['expiry_date'] ?? null, $replaces);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('status', 'Document uploaded.');
    }

    public function verify(Request $request, DoctorDocument $document): RedirectResponse
    {
        $this->authorize('verify', $document);
        $this->service->verify($document, $request->user());

        return back()->with('status', 'Document verified.');
    }

    public function reject(Request $request, DoctorDocument $document): RedirectResponse
    {
        $this->authorize('verify', $document);
        $data = $request->validate(['reason' => 'required|string|max:500']);
        try {
            $this->service->reject($document, $request->user(), $data['reason']);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('status', 'Document rejected.');
    }

    public function download(DoctorDocument $document): StreamedResponse
    {
        $this->authorize('download', $document);

        return $this->service->downloadResponse($document);
    }
}
