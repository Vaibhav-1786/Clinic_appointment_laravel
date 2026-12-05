@extends('layouts.app')
@section('title', 'Verify doctor')
@section('content')
<x-breadcrumbs :items="[['Doctor verification', route('admin.doctors.index')], ['Dr. '.$doctor->full_name, null]]" />
<div class="d-flex flex-wrap align-items-center gap-2 mb-3"><h1 class="h3 mb-0">Dr. {{ $doctor->full_name }}</h1><x-verification-badge :state="$state" /></div>
@if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="row g-4">
    <div class="col-lg-6">
        <div class="card mb-3"><div class="card-body"><h2 class="h5">Profile</h2><dl class="row mb-0">
            <dt class="col-5">Specialisation</dt><dd class="col-7">{{ $doctor->specialization ?: '—' }}</dd>
            <dt class="col-5">Qualification</dt><dd class="col-7">{{ $doctor->qualification ?: '—' }}</dd>
            <dt class="col-5">Registration no.</dt><dd class="col-7">{{ $doctor->registration_number ?: '—' }} @if ($doctor->registration_authority)<span class="small text-body-secondary">({{ $doctor->registration_authority }})</span>@endif</dd>
            <dt class="col-5">Account</dt><dd class="col-7">{{ $doctor->is_active && $doctor->user?->is_active ? 'Active' : 'Inactive' }}</dd>
            <dt class="col-5">Public QR page</dt><dd class="col-7">{{ $qr ? ($qr->is_active ? 'On' : 'Off') : 'Not created' }}</dd>
        </dl></div></div>
        <div class="card mb-3"><div class="card-body"><h2 class="h5">Clinic associations</h2>
            @forelse ($clinics as $c)<div class="d-flex justify-content-between border-top py-2"><span>{{ $c->name }}</span><span class="small text-body-secondary">{{ $c->status }}</span></div>@empty<p class="text-body-secondary mb-0">Not linked to any clinic.</p>@endforelse
        </div></div>
        <div class="card"><div class="card-body"><h2 class="h5">Documents (private)</h2>
            @forelse ($documents as $d)<div class="d-flex justify-content-between border-top py-2"><a href="{{ route('admin.documents.show', $d) }}">#{{ $d->id }} {{ str_replace('_', ' ', $d->doc_type) }}</a><x-status-badge :status="$d->status" /></div>@empty<p class="text-body-secondary mb-0">No documents on file.</p>@endforelse
        </div></div>
    </div>
    <div class="col-lg-6">
        <div class="card mb-3"><div class="card-body"><h2 class="h5">Decision</h2>
            @if (! $hasVerifiedDocument)<div class="alert alert-warning small">No verified, unexpired document is on file. Verify a document first, or tick the box below to confirm you checked the credentials yourself.</div>@endif
            @can('verify', $doctor)
            <form method="POST" action="{{ route('admin.doctors.verify', $doctor->id) }}" data-loading class="mb-4">@csrf
                <label class="form-label" for="note">Note @if (! $hasVerifiedDocument)<span class="text-danger">(required for manual check)</span>@endif</label>
                <textarea class="form-control mb-2" id="note" name="note" rows="2" maxlength="500">{{ old('note') }}</textarea>
                @if (! $hasVerifiedDocument)<div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="manual" name="manual" value="1" @checked(old('manual'))><label class="form-check-label" for="manual">I checked this doctor's credentials myself</label></div>@endif
                <button class="btn btn-success" type="submit"><i class="bi bi-patch-check me-1" aria-hidden="true"></i>{{ $state === 'VERIFIED' ? 'Re-confirm verification' : 'Verify doctor' }}</button>
            </form>
            <form method="POST" action="{{ route('admin.doctors.reject', $doctor->id) }}" data-loading>@csrf
                <label class="form-label" for="reason">Reason for declining / revoking (shown to the doctor)</label>
                <input class="form-control mb-2" id="reason" name="reason" maxlength="255" required>
                <button class="btn btn-outline-danger" type="submit">{{ $state === 'VERIFIED' ? 'Revoke verification' : 'Decline verification' }}</button>
            </form>
            @else<p class="text-body-secondary mb-0">You do not have permission to decide verification.</p>@endcan
        </div></div>
        <div class="card"><div class="card-body"><h2 class="h5">History</h2>
            @forelse ($history as $h)<div class="border-top py-2 small"><strong>{{ str_replace('_', ' ', $h->action) }}</strong> &middot; {{ $h->created_at?->format('d M Y H:i') }}<br><span class="text-body-secondary">{{ $h->description }}</span></div>@empty<p class="text-body-secondary mb-0">No decisions yet.</p>@endforelse
        </div></div>
    </div>
</div>
@endsection
