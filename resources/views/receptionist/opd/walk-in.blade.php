@extends('layouts.app')
@section('title', 'Walk-in')
@section('content')
<nav aria-label="Breadcrumb"><a href="{{ desk_route('queue') }}">&larr; OPD queue</a></nav>
<h1 class="h3 my-3">Register a walk-in</h1>
<div class="alert alert-info small" role="note">For a registered patient a real appointment is booked in a free slot today and the patient is checked in, using the same rules as normal booking. If no slot is free you can pick another slot or keep an <strong>unbooked walk-in</strong> (no invoice until it is linked to an appointment).</div>
@if (session('no_slot'))
    <div class="card border-warning mb-3"><div class="card-body">
        <h2 class="h6">No free slot with that doctor right now</h2>
        @if (count($slots))
            <p class="small mb-1">Free slots today (choose one below and submit again):</p>
            <p>@foreach ($slots as $s)<span class="badge text-bg-light border me-1">{{ substr($s['start'], 0, 5) }}</span>@endforeach</p>
        @else
            <p class="small mb-1">No other free slot is left today.</p>
        @endif
        <p class="small mb-0">Tick <em>Keep as unbooked walk-in</em> to issue a token without an appointment.</p>
    </div></div>
@endif
<form method="POST" action="{{ desk_route('opd.walk-in.store') }}" class="row g-3" data-walkin-form data-search-url="{{ desk_route('patients.search') }}" data-loading>
    @csrf
    <fieldset class="col-12"><legend class="h6">Patient</legend>
        <input type="hidden" name="patient_id" value="{{ old('patient_id', $selected['id'] ?? '') }}">
        <p class="mb-2">Selected: <strong data-walkin-chosen>{{ $selected ? $selected['full_name'].' ('.$selected['patient_code'].')' : 'none' }}</strong></p>
        <label class="form-label" for="wq">Search registered patient</label>
        <input class="form-control" id="wq" data-walkin-q autocomplete="off" aria-describedby="wstat">
        <p class="small text-body-secondary mb-1" id="wstat" data-walkin-status role="status" aria-live="polite">Type at least 3 characters (name, patient code or phone).</p>
        <div class="list-group mb-2" data-walkin-results></div>
        <div data-walkin-unregistered class="border rounded p-3">
            <p class="small mb-2">Not registered? Enter a name and phone for an unbooked token.</p>
            <div class="row g-2">
                <div class="col-md-6"><label class="form-label" for="wn">Name</label><input class="form-control @error('walk_in_name') is-invalid @enderror" id="wn" name="walk_in_name" maxlength="150" value="{{ old('walk_in_name') }}">@error('walk_in_name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-6"><label class="form-label" for="wp">Phone</label><input class="form-control @error('walk_in_phone') is-invalid @enderror" id="wp" name="walk_in_phone" maxlength="20" inputmode="tel" value="{{ old('walk_in_phone') }}">@error('walk_in_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            </div>
            <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="cnp" name="confirm_new_person" value="1" @checked(old('confirm_new_person'))><label class="form-check-label" for="cnp">I searched and this person is not registered</label></div>
        </div>
        @error('patient_id')<div class="text-danger small">{{ $message }}</div>@enderror
    </fieldset>
    <div class="col-md-4"><label class="form-label" for="wd">Doctor</label><select class="form-select @error('doctor_id') is-invalid @enderror" id="wd" name="doctor_id" required><option value="">Select a doctor</option>@foreach ($doctors as $d)<option value="{{ $d->id }}" @selected(old('doctor_id') == $d->id)>Dr. {{ $d->full_name }} — {{ $d->specialization }}</option>@endforeach</select>@error('doctor_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-4"><label class="form-label" for="wpr">Priority</label><select class="form-select" id="wpr" name="priority">@foreach ($priorities as $k => $label)<option value="{{ $k }}" @selected(old('priority', 'normal') === $k)>{{ $label }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label" for="ws">Slot (optional)</label><input class="form-control @error('slot_time') is-invalid @enderror" id="ws" name="slot_time" placeholder="HH:MM" value="{{ old('slot_time') }}" maxlength="8">@error('slot_time')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-12"><label class="form-label" for="wr">Reason for visit (optional)</label><input class="form-control" id="wr" name="visit_reason" maxlength="255" value="{{ old('visit_reason') }}"><div class="form-text">Keep this short and non-clinical; it is shown to reception staff.</div></div>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="wu" name="allow_unbooked" value="1" @checked(old('allow_unbooked'))><label class="form-check-label" for="wu">Keep as unbooked walk-in if no slot is free</label></div></div>
    <div class="col-12"><button class="btn btn-primary" type="submit">Issue token</button> <a class="btn btn-link" href="{{ desk_route('queue') }}">Cancel</a></div>
</form>
@endsection
