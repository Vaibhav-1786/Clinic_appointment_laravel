@extends('layouts.app')
@section('title', 'Health records')
@section('content')
<x-breadcrumbs :items="[['Dashboard', route('patient.dashboard')], ['Health records', null]]" />
<div class="cc-page-header mb-3"><h1 class="h3 mb-1">Health records</h1><p class="text-body-secondary mb-0">Only you can see this page. Doctors see these records only for patients they treat.</p>
    @if ($members->isNotEmpty())<nav class="mt-2" aria-label="Whose records"><span class="small me-2">Showing records for:</span>
        <a class="btn btn-sm {{ $memberId ? 'btn-outline-primary' : 'btn-primary' }}" href="{{ route('patient.records.index') }}">{{ $patient->full_name }} (me)</a>
        @foreach ($members as $m)<a class="btn btn-sm {{ $memberId === $m->id ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('patient.records.index', ['member' => $m->id]) }}">{{ $m->full_name }}</a>@endforeach</nav>@endif
</div>
<div class="row g-4">
    <div class="col-lg-8">
        <section class="card mb-4" aria-labelledby="h-vit"><div class="card-body"><h2 class="h5" id="h-vit"><i class="bi bi-heart-pulse me-1 text-brand" aria-hidden="true"></i>Vital signs</h2>
            @include('clinical._vitals-table', ['vitals' => $vitals])
            <details class="mt-3" {{ $errors->any() ? 'open' : '' }}><summary class="fw-semibold">Add a home reading</summary>
                <div class="mt-2">@include('clinical._vitals-form', ['action' => route('patient.records.vitals', $memberId ? ['member' => $memberId] : []), 'idp' => 'pv'])</div></details>
        </div></section>
        <section class="card mb-4" aria-labelledby="h-dx"><div class="card-body"><h2 class="h5" id="h-dx"><i class="bi bi-clipboard2-pulse me-1 text-brand" aria-hidden="true"></i>Diagnoses</h2>
            @forelse ($diagnoses as $dx)<div class="border-bottom py-2"><strong>{{ $dx->diagnosis_text }}</strong>@if ($dx->icd_code) <code>{{ $dx->icd_code }}</code>@endif
                <div class="small text-body-secondary">{{ $dx->appointment?->appointment_date?->format('d M Y') }} @if ($dx->appointment?->doctor) · Dr. {{ $dx->appointment->doctor->full_name }}@endif</div></div>
            @empty<p class="text-body-secondary mb-0">No diagnoses recorded yet.</p>@endforelse</div></section>
        <section class="card mb-4" aria-labelledby="h-rx"><div class="card-body"><h2 class="h5" id="h-rx"><i class="bi bi-capsule me-1 text-brand" aria-hidden="true"></i>Prescriptions</h2>
            @forelse ($prescriptions as $rx)<div class="d-flex flex-wrap justify-content-between align-items-center border-bottom py-2 gap-2">
                <div><a class="fw-semibold" href="{{ route('prescriptions.show', $rx) }}">Prescription #{{ $rx->id }}</a> <span class="badge text-bg-{{ $rx->status === 'finalized' ? 'success' : 'secondary' }}">{{ ucfirst($rx->status) }}</span>
                    <div class="small text-body-secondary">{{ $rx->prescription_date->format('d M Y') }} · Dr. {{ $rx->doctor->full_name }} · {{ $rx->prescriptionItems->pluck('medicine_name')->take(3)->implode(', ') }}{{ $rx->prescriptionItems->count() > 3 ? '…' : '' }}</div></div>
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('prescriptions.show', $rx) }}">View</a></div>
            @empty<p class="text-body-secondary mb-0">No prescriptions yet.</p>@endforelse</div></section>
    </div>
    <div class="col-lg-4"><div class="card"><div class="card-body"><h2 class="h6 text-uppercase text-body-secondary">Allergies on file</h2>
        <p class="mb-2">@if ($subject->allergies)<span class="badge text-bg-danger">{{ $subject->allergies }}</span>@else None recorded @endif</p>
        @if ($memberId)<a class="small" href="{{ route('patient.family.index') }}">Update in Family</a>@else<a class="small" href="{{ route('patient.profile.edit') }}">Update in my profile</a>@endif
        <p class="small text-body-secondary mt-3 mb-0">Doctors use your allergies to screen prescriptions. Keep this list current.</p></div></div></div>
</div>
@endsection
