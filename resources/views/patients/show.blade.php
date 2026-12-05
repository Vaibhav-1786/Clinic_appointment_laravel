@extends('layouts.app')
@section('title', 'Patient record')
@section('content')
<h1 class="h3 mb-3">{{ $patient->full_name }}</h1>
<div class="card"><div class="card-body">
    <dl class="row mb-0">
        <dt class="col-sm-3">Patient ID</dt><dd class="col-sm-9">{{ $patient->patient_code }}</dd>
        <dt class="col-sm-3">Date of birth</dt><dd class="col-sm-9">{{ $patient->dob?->format('d M Y') ?? '—' }}</dd>
        <dt class="col-sm-3">Gender</dt><dd class="col-sm-9">{{ $patient->gender ?? '—' }}</dd>
        <dt class="col-sm-3">Blood group</dt><dd class="col-sm-9">{{ $patient->blood_group ?? '—' }}</dd>
        <dt class="col-sm-3">Allergies</dt><dd class="col-sm-9">{{ $patient->allergies ?? '—' }}</dd>
        <dt class="col-sm-3">Emergency contact</dt><dd class="col-sm-9">{{ $patient->emergency_contact ?? '—' }}</dd>
        <dt class="col-sm-3">Phone</dt><dd class="col-sm-9">{{ $patient->user?->phone ?? '—' }}</dd>
        <dt class="col-sm-3">Email</dt><dd class="col-sm-9">{{ $patient->user?->email }}</dd>
    </dl>
</div></div>
<p class="text-body-secondary small mt-3">Basic profile only. Clinical records are shown to the patient and the treating doctor on their own screens; billing is migrated in a later milestone.</p>
@endsection
