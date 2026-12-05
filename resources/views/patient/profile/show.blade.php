@extends('layouts.app')
@section('title', 'My profile')
@section('content')
<x-breadcrumbs :items="[['Dashboard', route('patient.dashboard')], ['My profile', null]]" />
<div class="cc-page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex align-items-center gap-3"><span class="cc-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($patient->full_name, 0, 1)) }}</span>
        <div><h1 class="h3 mb-0">{{ $patient->full_name }}</h1><span class="text-body-secondary">Patient ID <strong>{{ $patient->patient_code }}</strong></span></div></div>
    <div class="d-flex gap-2"><a class="btn btn-primary" href="{{ route('patient.profile.edit') }}"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Edit profile</a>
        <a class="btn btn-outline-secondary" href="{{ route('account.security') }}"><i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Password &amp; security</a></div>
</div>
<div class="row g-4">
    <div class="col-lg-7">
        <div class="card mb-4"><div class="card-body">
            <h2 class="h5">Personal details</h2>
            <dl class="row mb-0">
                <dt class="col-sm-4">Full name</dt><dd class="col-sm-8">{{ $patient->full_name }}</dd>
                <dt class="col-sm-4">Date of birth</dt><dd class="col-sm-8">{{ $patient->dob?->format('d M Y') ?? '—' }}</dd>
                <dt class="col-sm-4">Gender</dt><dd class="col-sm-8">{{ $patient->gender ?? '—' }}</dd>
                <dt class="col-sm-4">Blood group</dt><dd class="col-sm-8">{{ $patient->blood_group ?? '—' }}</dd>
                <dt class="col-sm-4">Allergies</dt><dd class="col-sm-8">{{ $patient->allergies ?: '—' }}</dd>
                <dt class="col-sm-4">Emergency contact</dt><dd class="col-sm-8">{{ $patient->emergency_contact ?: '—' }}</dd>
            </dl>
        </div></div>
        <div class="card mb-4"><div class="card-body">
            <h2 class="h5">Contact &amp; address</h2>
            <dl class="row mb-0">
                <dt class="col-sm-4">Email (login)</dt><dd class="col-sm-8">{{ $user->email }} <span class="text-body-secondary small">- cannot be changed here</span></dd>
                <dt class="col-sm-4">Phone</dt><dd class="col-sm-8">{{ $user->phone ?: '—' }}</dd>
                <dt class="col-sm-4">Address</dt><dd class="col-sm-8">{{ $patient->address ?: '—' }}</dd>
                <dt class="col-sm-4">Area</dt><dd class="col-sm-8">{{ collect([$patient->area_label, $patient->city?->name, $patient->state?->name])->filter()->implode(', ') ?: '—' }}</dd>
            </dl>
        </div></div>
    </div>
    <div class="col-lg-5">
        <div class="row g-3 mb-4">
            <div class="col-6"><div class="card cc-stat"><div class="card-body"><div class="text-body-secondary small">Appointments</div><div class="fs-3">{{ $total }}</div></div></div></div>
            <div class="col-6"><div class="card cc-stat"><div class="card-body"><div class="text-body-secondary small">Completed</div><div class="fs-3">{{ $byStatus['COMPLETED'] ?? 0 }}</div></div></div></div>
            <div class="col-6"><a class="card cc-stat text-decoration-none" href="{{ route('patient.family.index') }}"><div class="card-body"><div class="text-body-secondary small">Family members</div><div class="fs-3">{{ $familyCount }}</div></div></a></div>
        </div>
        <div class="card mb-4"><div class="card-body">
            <h2 class="h5">Next appointment</h2>
            @if ($next)<p class="mb-1"><strong>{{ $next->appointment_date->format('D, d M Y') }}</strong> at {{ substr($next->appointment_time, 0, 5) }}</p><p class="text-body-secondary mb-2">Dr. {{ $next->doctor->full_name }} &middot; {{ $next->clinic->name }}</p><a href="{{ route('appointments.show', $next) }}">View details</a>
            @else<p class="text-body-secondary mb-2">No upcoming appointment.</p><a class="btn btn-sm btn-primary" href="{{ route('patient.appointments.create') }}">Book one</a>@endif
        </div></div>
        <div class="card"><div class="card-body">
            <div class="d-flex justify-content-between align-items-center"><h2 class="h5 mb-0">Recent appointments</h2><a href="{{ route('patient.appointments.index') }}" class="small">View all</a></div>
            @forelse ($recent as $a)
                <div class="d-flex justify-content-between align-items-start border-top pt-2 mt-2"><div><a href="{{ route('appointments.show', $a) }}">{{ $a->appointment_date->format('d M Y') }} {{ substr($a->appointment_time, 0, 5) }}</a><br><span class="small text-body-secondary">Dr. {{ $a->doctor->full_name }}@if($a->familyMember) &middot; for {{ $a->familyMember->full_name }}@endif</span></div><x-status-badge :status="$a->status" /></div>
            @empty<p class="text-body-secondary mt-2 mb-0">No appointments yet.</p>@endforelse
        </div></div>
    </div>
</div>
@endsection
