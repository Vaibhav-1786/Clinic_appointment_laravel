@extends('layouts.app')
@section('title', 'Prescription #'.$rx->id)
@section('content')
@php($role = auth()->user()->role)
<div class="d-flex flex-wrap justify-content-between gap-2 mb-3 d-print-none">
    <a class="btn btn-outline-secondary" href="{{ $role === 'patient' ? route('patient.records.index') : ($role === 'doctor' ? route('doctor.consultation.show', $rx->appointment_id) : desk_route('appointments.index')) }}"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back</a>
    <a class="btn btn-primary" href="{{ route('prescriptions.print', $rx) }}" target="_blank" rel="noopener"><i class="bi bi-printer me-1" aria-hidden="true"></i>Print view</a>
</div>
@include('prescriptions._document')
@if ($role === 'doctor' && $snapshot)<div class="mt-3 d-print-none">@include('clinical._interaction-report', ['report' => $snapshot, 'idSuffix' => 's'])
    @if ($rx->interaction_ack_reason)<p class="small mt-2">Warnings acknowledged by the prescriber: "{{ $rx->interaction_ack_reason }}"</p>@endif</div>@endif
@endsection
