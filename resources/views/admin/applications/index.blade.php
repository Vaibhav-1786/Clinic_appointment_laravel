@extends('layouts.app')
@section('title', 'Clinic & doctor applications')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><h1 class="h3 mb-0">Clinic &amp; doctor applications</h1><a class="btn btn-primary" href="{{ route('admin.doctors.create') }}"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Add verified doctor</a></div>
<p class="text-body-secondary mt-2">New doctors, clinics and hospitals waiting for an administrative decision. Open an application to review documents and approve, reject or request more information.</p>

@php
    $statusLabels = ['PENDING' => 'Pending', 'UNDER_REVIEW' => 'Under review', 'MORE_INFORMATION_REQUIRED' => 'Info requested', 'APPROVED' => 'Approved', 'REJECTED' => 'Rejected'];
    $orgLabels = ['clinic' => 'Clinic', 'hospital' => 'Hospital', 'diagnostic_center' => 'Diagnostic centre', 'multi_speciality_hospital' => 'Multi-speciality hospital', 'other' => 'Other'];
@endphp

<div class="d-flex flex-wrap gap-2 mb-3">
    @foreach ($statusLabels as $s => $label)
        <a class="btn btn-sm {{ ($f['status'] ?? '') === $s ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('admin.applications.index', ['status' => $s]) }}">{{ $label }} <span class="badge text-bg-light">{{ $counts[$s] ?? 0 }}</span></a>
    @endforeach
    @if (! empty($f['status']) || ! empty($f['type']) || ! empty($f['q']))
        <a class="btn btn-sm btn-link" href="{{ route('admin.applications.index') }}">Clear filters</a>
    @endif
</div>

<form class="row g-2 mb-3" method="GET" action="{{ route('admin.applications.index') }}" role="search">
    <div class="col-12 col-md-4"><label class="visually-hidden" for="app_q">Search applications</label><input class="form-control form-control-sm" id="app_q" type="search" name="q" value="{{ $f['q'] ?? '' }}" maxlength="100" placeholder="Name, e-mail or clinic"></div>
    <div class="col-auto">
        <label class="visually-hidden" for="app_status">Status</label>
        <select class="form-select form-select-sm" id="app_status" name="status">
            <option value="">Any status</option>
            @foreach ($statusLabels as $s => $label)
                <option value="{{ $s }}" @selected(($f['status'] ?? '') === $s)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-auto">
        <label class="visually-hidden" for="app_type">Request type</label>
        <select class="form-select form-select-sm" id="app_type" name="type">
            <option value="">New or existing clinic</option>
            <option value="new" @selected(($f['type'] ?? '') === 'new')>New clinic / hospital</option>
            <option value="existing" @selected(($f['type'] ?? '') === 'existing')>Joining existing clinic</option>
        </select>
    </div>
    <div class="col-auto"><button class="btn btn-sm btn-outline-primary" type="submit">Filter</button></div>
</form>

<div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Applications</caption>
<thead><tr><th scope="col">Applicant</th><th scope="col">Request</th><th scope="col">Documents</th><th scope="col">Status</th><th scope="col">Submitted</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
<tbody>
@forelse ($applications as $a)
<tr>
<th scope="row"><a href="{{ route('admin.applications.show', $a) }}">{{ $a->full_name }}</a><div class="small text-body-secondary fw-normal">{{ $a->specialization }}</div></th>
<td>
    @if ($a->existing_clinic_id)
        {{ $a->existingClinic?->name }} <span class="badge text-bg-secondary">Joining</span>
    @else
        {{ $a->clinic_name }} <span class="badge text-bg-info">New {{ $orgLabels[$a->org_type ?? 'clinic'] ?? 'clinic' }}</span>
    @endif
</td>
<td class="small">{{ $a->verified_documents_count }} / {{ $a->doctor_documents_count }} verified</td>
<td><x-status-badge :status="$a->status" /></td>
<td class="small">{{ $a->created_at?->format('Y-m-d H:i') }}</td>
<td class="text-end"><a class="btn btn-sm {{ in_array($a->status, ['APPROVED', 'REJECTED'], true) ? 'btn-outline-secondary' : 'btn-primary' }}" href="{{ route('admin.applications.show', $a) }}">{{ in_array($a->status, ['APPROVED', 'REJECTED'], true) ? 'View' : 'Review' }}<span class="visually-hidden"> application #{{ $a->id }}</span></a></td>
</tr>
@empty
<tr><td colspan="6" class="text-body-secondary">No applications found.</td></tr>
@endforelse
</tbody></table></div>
{{ $applications->links() }}
@endsection
