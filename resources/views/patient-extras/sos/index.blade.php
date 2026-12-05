@extends('layouts.app')
@section('title', 'Assistance request')
@section('content')
<h1 class="h3">Assistance request</h1>
<div class="alert alert-danger" role="alert"><strong>In an emergency, call your local emergency number now.</strong> This button only sends an in-app message to your clinic's staff. It does not call an ambulance or emergency services, and a staff response is not guaranteed.</div>
@if ($errors->any())<div class="alert alert-warning" role="alert"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
@if ($open)
<div class="card mb-4 border-warning"><div class="card-body">
    <div class="d-flex justify-content-between"><h2 class="h5">Open request</h2><x-status-badge :status="$open->status" /></div>
    <p class="mb-2">@if ($open->clinic)For <strong>{{ $open->clinic->name }}</strong> &middot; @endif sent {{ $open->created_at->format('d M Y H:i') }} @if ($open->acknowledged_at) &middot; acknowledged {{ $open->acknowledged_at->format('H:i') }}@endif</p>
    @if ($open->note)<p class="mb-2 text-body-secondary">Your message: {{ $open->note }}</p>@endif
    @if ($alertFailed)<p class="mb-2 text-danger"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Your request is listed for the clinic's front desk, but no staff alert could be delivered. Please also contact the clinic directly.</p>@endif
    <form method="POST" action="{{ route('patient.sos.cancel', $open) }}" data-confirm="Cancel this request?">@csrf<button class="btn btn-outline-secondary" type="submit">Cancel request</button></form>
</div></div>
@elseif ($clinics->isEmpty())
<div class="alert alert-info" role="status">You can send an in-app request once you have an appointment with a clinic, so that it reaches the right front desk. Until then, please contact your clinic directly.</div>
@else
<form method="POST" action="{{ route('patient.sos.store') }}" class="card card-body mb-4" style="max-width:560px" data-loading>@csrf
    @if ($clinics->count() > 1)
    <label class="form-label" for="clinic_id">Which clinic is this for?</label>
    <select id="clinic_id" name="clinic_id" class="form-select mb-3 @error('clinic_id') is-invalid @enderror" required>
        <option value="">Choose a clinic</option>
        @foreach ($clinics as $c)<option value="{{ $c->id }}" @selected((string) old('clinic_id') === (string) $c->id)>{{ $c->name }}</option>@endforeach
    </select>
    @else
    <p class="mb-3">Clinic: <strong>{{ $clinics->first()->name }}</strong></p>
    @endif
    <label class="form-label" for="note">Short message for staff (optional)</label><input id="note" name="note" class="form-control mb-3" maxlength="250" value="{{ old('note') }}">
    <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="confirm" required><label class="form-check-label" for="confirm">I understand this is not a call to emergency services.</label></div>
    <div><button class="btn btn-danger btn-lg" type="submit"><i class="bi bi-life-preserver" aria-hidden="true"></i> Send in-app request</button></div></form>
@endif
<div class="card mb-4"><div class="card-body"><h2 class="h6">Your emergency contact</h2><p class="mb-0">{{ $patient->emergency_contact ?: 'Not set' }} <a href="{{ route('patient.profile.edit') }}">Update in your profile</a></p></div></div>
<h2 class="h5">History</h2>
@forelse ($history as $h)
<div class="border-bottom py-2 d-flex justify-content-between gap-3"><span>#{{ $h->id }} - {{ $h->created_at->format('d M Y H:i') }}@if ($h->clinic) &middot; {{ $h->clinic->name }}@endif
    @if ($h->resolved_at) <span class="text-body-secondary">&middot; resolved {{ $h->resolved_at->format('d M H:i') }}</span>@endif
    @if ($h->cancelled_at) <span class="text-body-secondary">&middot; cancelled {{ $h->cancelled_at->format('d M H:i') }}</span>@endif
    @if ($svc->alertFailed($h)) <span class="text-danger">&middot; staff alert not delivered</span>@endif</span><x-status-badge :status="$h->status" /></div>
@empty<p class="text-body-secondary">No requests yet.</p>@endforelse
@endsection
