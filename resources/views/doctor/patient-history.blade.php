@extends('layouts.app')
@section('title', 'Patient history')
@section('content')
<x-breadcrumbs :items="[['Appointments', route('doctor.appointments.index')], ['Patient history', null]]" />
<div class="cc-page-header mb-3"><h1 class="h3 mb-1">{{ $subject->full_name }} <small class="text-body-secondary">{{ $patient->patient_code }}@if ($memberId) · family member of {{ $patient->full_name }}@endif</small></h1>
    @if ($otherSubjects->isNotEmpty() || $memberId)<nav class="small mb-2" aria-label="Switch person">Records for:
        @if ($canSeeSelf)<a class="me-2 {{ $memberId ? '' : 'fw-bold' }}" href="{{ route('doctor.patients.history', $patient) }}">{{ $patient->full_name }} (account holder)</a>@endif
        @foreach ($otherSubjects as $m)<a class="me-2 {{ $memberId === $m->id ? 'fw-bold' : '' }}" href="{{ route('doctor.patients.history', [$patient, 'member' => $m->id]) }}">{{ $m->full_name }}</a>@endforeach</nav>@endif
    <p class="mb-0">Allergies: @if ($subject->allergies)<span class="badge text-bg-danger">{{ $subject->allergies }}</span>@else <span class="text-body-secondary">none recorded</span>@endif</p>
    <p class="small text-body-secondary mb-0">You see vital signs, plus the diagnoses, prescriptions and notes <strong>you</strong> recorded. Other doctors' entries are not shown.</p></div>
<section class="card mb-4" aria-labelledby="hv"><div class="card-body"><h2 class="h5" id="hv">Vital signs</h2>@include('clinical._vitals-table', ['vitals' => $vitals])</div></section>
<section class="card mb-4" aria-labelledby="hd"><div class="card-body"><h2 class="h5" id="hd">Your diagnoses</h2>
    @forelse ($diagnoses as $dx)<div class="border-bottom py-2"><strong>{{ $dx->diagnosis_text }}</strong>@if ($dx->icd_code) <code>{{ $dx->icd_code }}</code>@endif <span class="small text-body-secondary">{{ $dx->appointment?->appointment_date?->format('d M Y') }}</span></div>@empty<p class="text-body-secondary mb-0">None.</p>@endforelse</div></section>
<section class="card mb-4" aria-labelledby="hr"><div class="card-body"><h2 class="h5" id="hr">Your prescriptions</h2>
    @forelse ($prescriptions as $rx)<div class="border-bottom py-2"><a href="{{ route('prescriptions.show', $rx) }}">#{{ $rx->id }}</a> <span class="badge text-bg-{{ $rx->status === 'finalized' ? 'success' : 'secondary' }}">{{ ucfirst($rx->status) }}</span> {{ $rx->prescription_date->format('d M Y') }} — {{ $rx->prescriptionItems->pluck('medicine_name')->implode(', ') }}</div>@empty<p class="text-body-secondary mb-0">None.</p>@endforelse</div></section>
<section class="card mb-4" aria-labelledby="hn"><div class="card-body"><h2 class="h5" id="hn">Your consultation notes</h2>
    @forelse ($notes as $n)<div class="border-bottom py-2"><a href="{{ route('doctor.consultation.show', $n->appointment_id) }}">{{ $n->appointment?->appointment_date?->format('d M Y') }}</a> <span class="badge text-bg-{{ $n->status === 'signed' ? 'success' : 'warning' }}">{{ ucfirst($n->status) }}</span> — {{ \Illuminate\Support\Str::limit($n->assessment ?: $n->chief_complaint, 120) }}</div>@empty<p class="text-body-secondary mb-0">None.</p>@endforelse</div></section>
@endsection
