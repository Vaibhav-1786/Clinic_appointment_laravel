@extends('layouts.app')
@section('title', 'Verification')
@section('content')
<div class="cc-page-header"><h1 class="h3 mb-1">Profile verification</h1><p class="text-body-secondary mb-0">An administrator reviews your credentials and decides. Registering does not verify you.</p></div>
<div class="card mb-3"><div class="card-body">
    <p class="mb-2">Status: <x-verification-badge :state="$state" /></p>
    @if ($state === 'VERIFIED')<p class="mb-0 text-body-secondary">Your public profile and clinic listings show the verified badge.@if ($badge?->granted_at) Verified on {{ $badge->granted_at->format('d M Y') }}.@endif</p>
    @elseif ($state === 'REJECTED')<p class="mb-1">Reason: <strong>{{ $doctor->rejection_reason ?: 'No reason recorded.' }}</strong></p><p class="mb-0 text-body-secondary">Contact the administrator, fix the point above, and ask for a new review.</p>
    @else<p class="mb-0 text-body-secondary">Your verification is waiting for an administrator's decision. No badge is shown until then.</p>@endif
</div></div>
<div class="card"><div class="card-body"><h2 class="h5">Documents on file</h2>
    @forelse ($documents as $d)
        <div class="d-flex justify-content-between border-top py-2"><span>{{ str_replace('_', ' ', ucfirst($d->doc_type)) }}@if ($d->expiry_date) <span class="small text-body-secondary">expires {{ $d->expiry_date->format('d M Y') }}</span>@endif @if ($d->rejection_reason)<span class="small text-danger">- {{ $d->rejection_reason }}</span>@endif</span><x-status-badge :status="$d->status" /></div>
    @empty<p class="text-body-secondary mb-0">No documents are on file yet.</p>@endforelse
</div></div>
@endsection
