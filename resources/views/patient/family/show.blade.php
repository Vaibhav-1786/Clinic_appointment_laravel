@extends('layouts.app')
@section('title', $member->full_name)
@section('content')
<x-breadcrumbs :items="[['Dashboard', route('patient.dashboard')], ['Family', route('patient.family.index')], [$member->full_name, null]]" />
<div class="cc-page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex align-items-center gap-3"><span class="cc-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($member->full_name, 0, 1)) }}</span><div><h1 class="h3 mb-0">{{ $member->full_name }} @unless($member->is_active)<span class="badge text-bg-secondary fs-6">Removed</span>@endunless</h1><span class="text-body-secondary">{{ $member->relationship }}</span></div></div>
    @if ($member->is_active)<div class="d-flex gap-2">
        <a class="btn btn-primary" href="{{ route('patient.appointments.create', ['family_member_id' => $member->id]) }}"><i class="bi bi-calendar-plus me-1" aria-hidden="true"></i>Book appointment</a>
        <a class="btn btn-outline-secondary" href="{{ route('patient.family.edit', $member) }}">Edit</a>
        <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#removeModal">Remove</button></div>@endif
</div>
<div class="row g-4">
    <div class="col-lg-6"><div class="card"><div class="card-body"><h2 class="h5">Details</h2><dl class="row mb-0">
        <dt class="col-sm-5">Date of birth</dt><dd class="col-sm-7">{{ $member->dob?->format('d M Y') ?? '—' }}@if($member->dob) <span class="text-body-secondary">({{ $member->dob->age }} yrs)</span>@endif</dd>
        <dt class="col-sm-5">Gender</dt><dd class="col-sm-7">{{ $member->gender ?? '—' }}</dd>
        <dt class="col-sm-5">Blood group</dt><dd class="col-sm-7">{{ $member->blood_group ?? '—' }}</dd>
        <dt class="col-sm-5">Mobile</dt><dd class="col-sm-7">{{ $member->mobile_number ?: '—' }}</dd>
        <dt class="col-sm-5">Emergency contact</dt><dd class="col-sm-7">{{ $member->emergency_contact ?: '—' }}</dd>
        <dt class="col-sm-5">Address</dt><dd class="col-sm-7">{{ $member->address ?: '—' }}</dd>
        <dt class="col-sm-5">Allergies</dt><dd class="col-sm-7">{{ $member->allergies ?: '—' }}</dd></dl></div></div></div>
    <div class="col-lg-6">
        <div class="card mb-3"><div class="card-body"><h2 class="h5">Appointments</h2>
            @forelse ($appointments as $a)<div class="d-flex justify-content-between border-top pt-2 mt-2"><a href="{{ route('appointments.show', $a) }}">{{ $a->appointment_date->format('d M Y') }} {{ substr($a->appointment_time, 0, 5) }}</a><span class="small text-body-secondary">Dr. {{ $a->doctor->full_name }}</span><x-status-badge :status="$a->status" /></div>
            @empty<p class="text-body-secondary mb-0">No appointments for {{ $member->full_name }} yet.</p>@endforelse</div></div>
    </div>
</div>
@if ($member->is_active)
<div class="modal fade" id="removeModal" tabindex="-1" aria-labelledby="removeModalLabel" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" method="POST" action="{{ route('patient.family.destroy', $member) }}" data-loading>@csrf @method('DELETE')
    <div class="modal-header"><h2 class="modal-title fs-5" id="removeModalLabel">Remove {{ $member->full_name }}?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">They will no longer appear when booking. Their past appointments stay on your account.</div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep</button><button type="submit" class="btn btn-danger">Remove</button></div></form></div></div>
@endif
@endsection
