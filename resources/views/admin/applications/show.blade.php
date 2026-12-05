@extends('layouts.app')
@section('title', 'Application #'.$application->id)
@section('content')
@php
    $isNew = ! $application->existing_clinic_id;
    $decided = in_array($application->status, ['APPROVED', 'REJECTED'], true);
    $orgLabels = ['clinic' => 'Clinic', 'hospital' => 'Hospital', 'diagnostic_center' => 'Diagnostic centre', 'multi_speciality_hospital' => 'Multi-speciality hospital', 'other' => 'Other'];
    $docLabels = ['degree_certificate' => 'Degree certificate', 'medical_registration_certificate' => 'Medical registration certificate', 'identity_proof' => 'Identity proof', 'additional_certificate' => 'Additional certificate', 'profile_photo' => 'Profile photo'];
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
    <h1 class="h3 mb-0">Application #{{ $application->id }} — {{ $application->full_name }}</h1>
    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.applications.index') }}">All applications</a>
</div>
<p class="mt-2"><x-status-badge :status="$application->status" /> <span class="badge text-bg-{{ $isNew ? 'info' : 'secondary' }}">{{ $isNew ? 'New '.($orgLabels[$application->org_type ?? 'clinic'] ?? 'clinic') : 'Joining existing clinic' }}</span></p>

@if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
@if (session('credentials'))
    @php($cr = session('credentials'))
    <x-ui.credentials title="Doctor details (system generated)" :rows="['Doctor ID' => $cr['doctor_code'], 'Clinic / Hospital ID' => $cr['clinic_code'], 'Clinic / Hospital' => $cr['clinic_name']]" note="The doctor sets their own password from the e-mailed link, then logs in with Doctor ID + Clinic ID + password." />
@endif
@if ($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
@if ($application->status === 'MORE_INFORMATION_REQUIRED' && $application->info_requested_note)
    <div class="alert alert-warning" role="status"><strong>Information requested</strong> ({{ $application->info_requested_at?->format('Y-m-d H:i') }}): {{ $application->info_requested_note }}</div>
@endif
@if ($application->status === 'REJECTED' && $application->rejection_reason)
    <div class="alert alert-danger" role="status"><strong>Rejected:</strong> {{ $application->rejection_reason }}</div>
@endif
@if ($application->status === 'APPROVED')
    <div class="alert alert-success" role="status">
        Approved{{ $application->reviewed_at ? ' on '.$application->reviewed_at->format('Y-m-d H:i') : '' }}.
        @if ($application->resultingClinic) Clinic: <a href="{{ route('admin.clinics.show', $application->resultingClinic) }}">{{ $application->resultingClinic->name }}</a>.@endif
        @if ($application->resultingDoctor) Doctor: {{ $application->resultingDoctor->full_name }} ({{ $application->resultingDoctor->doctor_code }}).@endif
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-6">
        <h2 class="h5">Applicant</h2>
        <dl class="row small">
            <dt class="col-sm-4">Email</dt><dd class="col-sm-8">{{ $application->email }}</dd>
            <dt class="col-sm-4">Mobile</dt><dd class="col-sm-8">{{ $application->mobile ?? '—' }}</dd>
            <dt class="col-sm-4">Specialization</dt><dd class="col-sm-8">{{ $application->specialization ?? '—' }}</dd>
            <dt class="col-sm-4">Qualification</dt><dd class="col-sm-8">{{ $application->qualification ?? '—' }}{{ $application->university ? ' — '.$application->university : '' }}</dd>
            <dt class="col-sm-4">Experience</dt><dd class="col-sm-8">{{ $application->experience_years !== null ? $application->experience_years.' years' : '—' }}</dd>
            <dt class="col-sm-4">Registration #</dt><dd class="col-sm-8">{{ $application->registration_number ?? '—' }}@if ($application->registration_authority) ({{ $application->registration_authority }})@endif</dd>
            <dt class="col-sm-4">Consultation fee</dt><dd class="col-sm-8">{{ $application->consultation_fee !== null ? $application->consultation_fee : '—' }}</dd>
        </dl>
        <p class="text-body-secondary small">Registration number is self-reported on the application. No external licensing-authority verification integration exists — any approval here is a manual administrative review only.</p>

        <h2 class="h5">{{ $isNew ? 'New organisation' : 'Clinic' }}</h2>
        @if (! $isNew)
            <p>Joining existing clinic: <strong>{{ $application->existingClinic?->name }}</strong></p>
        @else
            <dl class="row small">
                <dt class="col-sm-4">Name</dt><dd class="col-sm-8"><strong>{{ $application->clinic_name }}</strong></dd>
                <dt class="col-sm-4">Type</dt><dd class="col-sm-8">{{ $orgLabels[$application->org_type ?? 'clinic'] ?? 'Clinic' }}</dd>
                <dt class="col-sm-4">Address</dt><dd class="col-sm-8">{{ $application->clinic_address ?? '—' }}{{ $application->clinic_pincode ? ', '.$application->clinic_pincode : '' }}</dd>
                <dt class="col-sm-4">Phone</dt><dd class="col-sm-8">{{ $application->clinic_phone ?? '—' }}</dd>
                <dt class="col-sm-4">Email</dt><dd class="col-sm-8">{{ $application->clinic_email ?? '—' }}</dd>
                <dt class="col-sm-4">Hours</dt><dd class="col-sm-8">{{ $application->opening_time ? substr($application->opening_time, 0, 5) : '—' }} &ndash; {{ $application->closing_time ? substr($application->closing_time, 0, 5) : '—' }}</dd>
                <dt class="col-sm-4">Emergency service</dt><dd class="col-sm-8">{{ $application->emergency_service ? 'Yes' : 'No' }}</dd>
                @if ($application->about)<dt class="col-sm-4">About</dt><dd class="col-sm-8">{{ $application->about }}</dd>@endif
            </dl>
        @endif

        <h2 class="h5">Documents</h2>
        <ul class="list-group mb-3">
        @forelse ($application->doctorDocuments as $d)
            <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span><a href="{{ route('admin.documents.show', $d) }}">{{ $docLabels[$d->doc_type] ?? $d->doc_type }}</a> <span class="small text-body-secondary">{{ $d->original_name }}</span></span>
                <span class="d-flex align-items-center gap-2">
                    <x-status-badge :status="$d->status" />
                    @if ($d->status === 'PENDING' && ! $decided)
                        <form method="POST" action="{{ route('admin.documents.verify', $d) }}">@csrf<button class="btn btn-sm btn-outline-success" type="submit">Verify<span class="visually-hidden"> {{ $docLabels[$d->doc_type] ?? $d->doc_type }}</span></button></form>
                    @endif
                </span>
            </li>
        @empty
            <li class="list-group-item text-body-secondary">No documents uploaded yet.</li>
        @endforelse
        </ul>

        @unless ($decided)
        <form method="POST" action="{{ route('admin.applications.documents.upload', $application) }}" enctype="multipart/form-data" class="mb-4">
            @csrf
            <div class="mb-2"><label class="form-label" for="doc_type">Document type</label>
                <select class="form-select" id="doc_type" name="doc_type" required>
                    @foreach ($docLabels as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="mb-2"><label class="form-label" for="file">File (PDF/JPG/PNG, max 10&nbsp;MB)</label><input class="form-control" id="file" type="file" name="file" required></div>
            <div class="row g-2 mb-2">
                <div class="col"><label class="form-label small" for="issue_date">Issue date</label><input class="form-control form-control-sm" id="issue_date" type="date" name="issue_date"></div>
                <div class="col"><label class="form-label small" for="expiry_date">Expiry date</label><input class="form-control form-control-sm" id="expiry_date" type="date" name="expiry_date"></div>
            </div>
            <button class="btn btn-sm btn-outline-secondary" type="submit">Upload document</button>
        </form>
        @endunless
    </div>

    <div class="col-lg-6">
        <h2 class="h5">Review</h2>
        @if ($decided)
            <p class="text-body-secondary">This application has been decided and can no longer be changed.</p>
        @else
            <div class="card mb-3"><div class="card-body">
                <h3 class="h6">Approval checklist</h3>
                <ul class="list-unstyled small mb-0">
                    @foreach ($requiredDocuments as $type)
                        @php($doc = $application->doctorDocuments->where('doc_type', $type)->sortByDesc('id')->first())
                        <li>
                            @if ($doc && $doc->status === 'VERIFIED')<i class="bi bi-check-circle-fill text-success" aria-hidden="true"></i><span class="visually-hidden">Done:</span>
                            @else<i class="bi bi-circle text-body-secondary" aria-hidden="true"></i><span class="visually-hidden">Outstanding:</span>@endif
                            {{ $docLabels[$type] }} — {{ $doc ? ucfirst(strtolower($doc->status)) : 'not uploaded' }}
                        </li>
                    @endforeach
                    @if ($unverifiedCount > 0)<li class="text-warning-emphasis mt-1">{{ $unverifiedCount }} uploaded document(s) are not verified yet — every document must be verified.</li>@endif
                </ul>
            </div></div>

            <div class="d-flex flex-wrap gap-2 mb-3">
                @if ($application->status === 'PENDING')
                <form method="POST" action="{{ route('admin.applications.start-review', $application) }}">@csrf<button class="btn btn-sm btn-outline-primary" type="submit">Start review</button></form>
                @endif
                <form method="POST" action="{{ route('admin.applications.approve', $application) }}" onsubmit="return confirm('Approve this application? This creates/updates the clinic and activates the doctor record.');">@csrf
                    <button class="btn btn-sm btn-success" type="submit" @disabled(! $readyToApprove) @if (! $readyToApprove) aria-describedby="approve-hint" @endif>Approve</button>
                </form>
            </div>
            @if (! $readyToApprove)<p id="approve-hint" class="small text-body-secondary">Approval unlocks once the three required documents are uploaded and every document is verified.</p>@endif

            <form method="POST" action="{{ route('admin.applications.reject', $application) }}" class="row g-2 mb-3" onsubmit="return confirm('Reject this application?');">
                @csrf
                <div class="col-auto"><label class="visually-hidden" for="reject_reason">Rejection reason</label><input class="form-control form-control-sm" id="reject_reason" type="text" name="reason" maxlength="255" placeholder="Rejection reason" required></div>
                <div class="col-auto"><button class="btn btn-sm btn-outline-danger" type="submit">Reject</button></div>
            </form>
            <form method="POST" action="{{ route('admin.applications.request-info', $application) }}" class="row g-2 mb-3">
                @csrf
                <div class="col-auto"><label class="visually-hidden" for="info_note">What is missing</label><input class="form-control form-control-sm" id="info_note" type="text" name="note" maxlength="500" placeholder="What's missing?" required></div>
                <div class="col-auto"><button class="btn btn-sm btn-outline-warning" type="submit">Request more information</button></div>
            </form>
        @endif

        <h2 class="h5">Timeline</h2>
        <ul class="list-group">
        @forelse ($application->applicationTimelineEvents as $e)
            <li class="list-group-item small"><strong>{{ $e->step_key }}</strong> — {{ $e->status }} — {{ $e->comment }} <span class="text-body-secondary">({{ $e->created_at?->format('Y-m-d H:i') }})</span></li>
        @empty
            <li class="list-group-item text-body-secondary">No timeline events yet.</li>
        @endforelse
        </ul>
    </div>
</div>
@endsection
