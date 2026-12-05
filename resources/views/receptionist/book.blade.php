@extends('layouts.app')
@section('title', 'Book for a patient')
@section('content')
<x-breadcrumbs :items="[['Dashboard', route(auth()->user()?->role === 'doctor' ? 'doctor.dashboard' : 'receptionist.dashboard')], ['Book for a patient', null]]" />
<div class="cc-page-header"><h1 class="h3 mb-1">Book an appointment for a patient</h1><p class="text-body-secondary mb-0">For phone calls and in-person requests. Slots come from the same live availability patients see, and are re-checked when you save.</p></div>
@if ($errors->any() && ! $errors->hasBag('walkin'))<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="row g-4">
<div class="col-lg-7">
<form method="POST" action="{{ desk_route('book.store') }}" id="phone-booking" data-phone-booking data-loading novalidate
      data-search-url="{{ desk_route('patients.search') }}" data-family-url-template="{{ desk_route('patients.family', 0) }}" data-doctors-url="{{ route('appointments.doctors') }}" data-clinic-id="{{ $clinicId }}"
      @if($selected) data-selected-id="{{ $selected['id'] }}" data-selected-name="{{ $selected['full_name'] }}" data-selected-code="{{ $selected['patient_code'] }}" @endif>
    @csrf
    <div class="card mb-3"><div class="card-body">
        <h2 class="h5">1. Patient</h2>
        <input type="hidden" name="patient_id" id="patient_id" value="{{ old('patient_id', $selected['id'] ?? '') }}">
        <div data-patient-picker>
            <label class="form-label" for="patient_q">Search by name, patient ID or phone</label>
            <input id="patient_q" type="search" class="form-control" autocomplete="off" maxlength="100" placeholder="At least 3 characters" aria-describedby="patient_q_help">
            <div id="patient_q_help" class="form-text" data-patient-status role="status" aria-live="polite">Results show only name, patient ID, last 4 digits of the phone and birth year.</div>
            <div class="list-group mt-2" data-patient-results></div>
        </div>
        <div class="alert alert-success d-none align-items-center justify-content-between mt-3 mb-0" data-patient-selected role="status"><span>Booking for <strong data-selected-name></strong> <span class="text-body-secondary" data-selected-code></span></span><button type="button" class="btn btn-sm btn-outline-secondary" data-patient-clear>Change</button></div>
        @error('patient_id')<div class="text-danger small mt-2" role="alert">{{ $message }}</div>@enderror
        <div class="mt-3 d-none" data-family-wrap><label class="form-label" for="family_member_id">Who is the appointment for?</label><select id="family_member_id" name="family_member_id" class="form-select"><option value="">The patient themselves</option></select></div>
    </div></div>

    <div class="card mb-3"><div class="card-body">
        <h2 class="h5">2. Doctor and time</h2>
        <div class="mb-3"><label class="form-label" for="doctor_id">Doctor *</label><select id="doctor_id" name="doctor_id" class="form-select @error('doctor_id') is-invalid @enderror" data-selected="{{ old('doctor_id') }}" required><option value="">Loading doctors...</option></select>@error('doctor_id')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text text-danger" data-lookup-status role="status"></div></div>
        @include('appointments._slot-picker', ['dateName' => 'requested_date', 'timeName' => 'requested_time', 'doctorSelector' => '#doctor_id', 'clinicId' => $clinicId, 'idPrefix' => 'ph'])
        <div class="mb-3"><label class="form-label" for="reason">Reason / notes</label><textarea id="reason" name="reason" rows="2" maxlength="1000" class="form-control">{{ old('reason') }}</textarea></div>
        <div class="mb-0"><label class="form-label" for="consultation_mode">Visit type</label><select id="consultation_mode" name="consultation_mode" class="form-select"><option value="IN_PERSON" @selected(old('consultation_mode') !== 'ONLINE')>In person</option><option value="ONLINE" @selected(old('consultation_mode') === 'ONLINE')>Online</option></select></div>
    </div></div>

    <div class="card mb-3"><div class="card-body">
        <h2 class="h5">3. How was it received, and what happens next?</h2>
        <fieldset class="mb-3"><legend class="form-label fs-6">Received by *</legend>
            @foreach ($methods as $v => $label)<div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="method" id="method_{{ $v }}" value="{{ $v }}" @checked(old('method', 'phone') === $v)><label class="form-check-label" for="method_{{ $v }}">{{ $label }}</label></div>@endforeach
            @error('method')<div class="text-danger small" role="alert">{{ $message }}</div>@enderror</fieldset>
        <fieldset><legend class="form-label fs-6">After saving *</legend>
            <div class="form-check"><input class="form-check-input" type="radio" name="outcome" id="outcome_confirm" value="confirm" @checked(old('outcome', $defaultOutcome) === 'confirm')><label class="form-check-label" for="outcome_confirm"><strong>Confirm now</strong> - reserve the slot and notify the patient</label></div>
            <div class="form-check"><input class="form-check-input" type="radio" name="outcome" id="outcome_pending" value="pending" @checked(old('outcome', $defaultOutcome) === 'pending')><label class="form-check-label" for="outcome_pending"><strong>Save as pending</strong> - goes to the request queue for review; the slot is not reserved</label></div>
            @error('outcome')<div class="text-danger small" role="alert">{{ $message }}</div>@enderror</fieldset>
    </div></div>
    <button class="btn btn-primary btn-lg" type="submit" data-phone-submit disabled><i class="bi bi-calendar-check me-1" aria-hidden="true"></i>Save booking</button>
    <a class="btn btn-link" href="{{ route(auth()->user()?->role === 'doctor' ? 'doctor.dashboard' : 'receptionist.dashboard') }}">Cancel</a>
</form>
</div>
<div class="col-lg-5">
    <div class="card"><div class="card-body">
        <h2 class="h5"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>New patient?</h2>
        <p class="text-body-secondary small">Register them here, then continue the booking. They receive an e-mail to set their own password - you never see or choose one.</p>
        <button class="btn btn-outline-primary mb-3" type="button" data-bs-toggle="collapse" data-bs-target="#walkin" aria-expanded="{{ ($errors->hasBag('walkin') || session('open_walkin')) ? 'true' : 'false' }}" aria-controls="walkin">Register a new patient</button>
        <div class="collapse {{ ($errors->hasBag('walkin') || session('open_walkin')) ? 'show' : '' }}" id="walkin">
            <form method="POST" action="{{ desk_route('patients.store') }}" data-loading novalidate>@csrf
                <x-form.input name="full_name" label="Full name" required bag="walkin" id="wk_name" />
                <x-form.input name="email" label="Email" type="email" required bag="walkin" id="wk_email" help="Used as their login; must not belong to an existing account." />
                <x-form.input name="mobile" label="Mobile" type="tel" required bag="walkin" id="wk_mobile" />
                <div class="row"><div class="col-6"><x-form.input name="dob" label="Date of birth" type="date" bag="walkin" id="wk_dob" /></div>
                    <div class="col-6 mb-3"><label class="form-label" for="wk_gender">Gender</label><select id="wk_gender" name="gender" class="form-select"><option value="">-</option>@foreach (['Male', 'Female', 'Other'] as $g)<option>{{ $g }}</option>@endforeach</select></div></div>
                <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirm_new_person" value="1" id="wk_confirm"><label class="form-check-label small" for="wk_confirm">Different person who shares a mobile number with an existing patient</label></div>
                <button class="btn btn-primary" type="submit">Register and continue</button>
            </form>
        </div>
    </div></div>
</div>
</div>
@endsection
