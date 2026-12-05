@extends('layouts.app')
@section('title', 'Book an appointment')
@section('content')
<h1 class="h3 mb-3">Book an appointment</h1>
<div class="card" style="max-width:46rem"><div class="card-body p-4">
    <form method="POST" action="{{ route('patient.appointments.request') }}" data-booking-form data-needs-slot data-loading novalidate
          data-clinics-url="{{ route('appointments.clinics') }}" data-doctors-url="{{ route('appointments.doctors') }}">
        @csrf
        <p class="text-body-secondary">Pick a clinic, a doctor and a time. Your request is sent to the clinic, which confirms it.</p>
        <div class="mb-2"><label class="form-label" for="clinic_q">Find a clinic</label><input id="clinic_q" type="search" class="form-control" placeholder="Type part of a clinic name" autocomplete="off"></div>
        <div class="mb-3"><label class="form-label" for="clinic_id">Clinic <span class="text-danger" aria-hidden="true">*</span></label>
            <select id="clinic_id" name="clinic_id" class="form-select @error('clinic_id') is-invalid @enderror" data-selected="{{ old('clinic_id', request('clinic_id')) }}" required><option value="">Loading clinics...</option></select>
            @error('clinic_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="mb-3"><label class="form-label" for="doctor_id">Doctor <span class="text-danger" aria-hidden="true">*</span></label>
            <select id="doctor_id" name="doctor_id" class="form-select @error('doctor_id') is-invalid @enderror" data-selected="{{ old('doctor_id', request('doctor_id')) }}" required><option value="">Select a clinic first</option></select>
            @error('doctor_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="form-text text-danger" data-lookup-status role="status"></div></div>

        @include('patient._fee-summary')
        @include('appointments._slot-picker', ['dateName' => 'requested_date', 'timeName' => 'requested_time', 'doctorSelector' => '#doctor_id', 'clinicSelector' => '#clinic_id', 'idPrefix' => 'book'])
        <p class="form-text">You can book up to {{ $horizon }} days ahead.</p>

        @if ($family->isNotEmpty())
            <div class="mb-3"><label class="form-label" for="family_member_id">Who is the appointment for?</label>
                <select id="family_member_id" name="family_member_id" class="form-select" data-family-select><option value="">Myself</option>@foreach ($family as $f)<option value="{{ $f->id }}" @selected((string) old('family_member_id', request('family_member_id')) === (string) $f->id)>{{ $f->full_name }} ({{ $f->relationship }})</option>@endforeach</select>
                <div class="form-text" data-family-summary role="status" aria-live="polite"></div></div>
        @endif
        <div class="mb-3"><label class="form-label" for="consultation_mode">Visit type</label>
            <select id="consultation_mode" name="consultation_mode" class="form-select"><option value="IN_PERSON" @selected(old('consultation_mode') !== 'ONLINE')>In person</option><option value="ONLINE" @selected(old('consultation_mode') === 'ONLINE')>Online</option></select></div>
        <div class="mb-3"><label class="form-label" for="reason">Reason for visit (optional)</label><textarea id="reason" name="reason" rows="2" maxlength="1000" class="form-control">{{ old('reason') }}</textarea>
            <div class="form-text">Visible to clinic staff. Do not include anything you would not want the reception desk to read.</div></div>
        <button class="btn btn-primary" type="submit">Send request</button>
        <a class="btn btn-link" href="{{ route('patient.appointments.index') }}">Cancel</a>
    </form>
</div></div>
<p class="mt-3">No suitable time? <a href="{{ route('patient.waitlist.index') }}">Join the waitlist</a> and we'll tell you when one opens up.</p>
@endsection
