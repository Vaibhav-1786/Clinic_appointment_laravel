@extends('layouts.app')
@section('title', 'My QR profile')
@section('content')
<div class="cc-page-header"><h1 class="h3 mb-1">My QR profile</h1><p class="text-body-secondary mb-0">Patients who scan this code open your public profile. It shows only professional details - never patient or login information.</p></div>
@if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
@if (! $qr)
    <div class="alert alert-warning">Your account is not active, so no QR code can be created yet.</div>
@elseif (! $baseUrlOk)
    <div class="alert alert-warning">The public web address of this site is not set up correctly, so no QR code can be shown yet. Ask your administrator to set <code>PUBLIC_BASE_URL</code> (https address, no path).</div>
@else
<div class="row g-4">
    <div class="col-md-5"><div class="card"><div class="card-body text-center">
        <div class="mx-auto" style="max-width:320px" id="qr-art">{!! $svg !!}</div>
        <div class="d-flex flex-wrap gap-2 justify-content-center mt-3">
            <a class="btn btn-primary btn-sm" href="{{ route('doctor.qr.image', ['download' => 1]) }}"><i class="bi bi-download me-1" aria-hidden="true"></i>Download (SVG)</a>
            <button class="btn btn-outline-secondary btn-sm" type="button" id="qr-print"><i class="bi bi-printer me-1" aria-hidden="true"></i>Print</button>
        </div>
    </div></div></div>
    <div class="col-md-7"><div class="card mb-3"><div class="card-body">
        <h2 class="h5">Status</h2>
        <p class="mb-2">Public page:
            @if ($visible)<span class="badge text-bg-success">On</span>
            @elseif (! $qr->is_active)<span class="badge text-bg-secondary">Off (you switched it off)</span>
            @else<span class="badge text-bg-warning">Unavailable - you are not linked to an active, approved clinic</span>@endif
        </p>
        <p class="mb-2">Verification: <x-verification-badge :state="$verification" /> <a class="small ms-1" href="{{ route('doctor.verification.show') }}">Details</a></p>
        <label class="form-label small mb-1" for="qr-url">Link inside the QR code</label>
        <div class="input-group"><input class="form-control" id="qr-url" type="text" readonly value="{{ $url }}"><button class="btn btn-outline-secondary" type="button" id="qr-copy">Copy</button></div>
        <p class="small text-body-secondary mt-2 mb-0">The code stays the same when you edit your profile. Created {{ $qr->created_at?->format('d M Y') }}@if ($qr->regenerated_count) &middot; regenerated {{ $qr->regenerated_count }} time(s)@endif.</p>
    </div></div>
    <div class="card"><div class="card-body d-flex flex-wrap gap-2">
        <form method="POST" action="{{ route('doctor.qr.toggle') }}" data-loading>@csrf<input type="hidden" name="active" value="{{ $qr->is_active ? 0 : 1 }}"><button class="btn btn-outline-secondary btn-sm" type="submit">{{ $qr->is_active ? 'Turn public page off' : 'Turn public page on' }}</button></form>
        <form method="POST" action="{{ route('doctor.qr.regenerate') }}" data-loading id="qr-regen">@csrf<button class="btn btn-outline-danger btn-sm" type="submit">Create a new QR code</button></form>
    </div><div class="card-footer small text-body-secondary">Creating a new code makes every printed copy of the old one stop working.</div></div></div>
</div>
@endif
<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    var p = document.getElementById('qr-print'); if (p) p.addEventListener('click', function () { window.print(); });
    var c = document.getElementById('qr-copy'), u = document.getElementById('qr-url');
    if (c && u) c.addEventListener('click', function () { u.select(); try { navigator.clipboard.writeText(u.value); c.textContent = 'Copied'; } catch (e) { document.execCommand('copy'); } });
    var f = document.getElementById('qr-regen');
    if (f) { f.addEventListener('submit', function (e) { if (!window.confirm('Create a new QR code? Printed copies of the old code will stop working.')) e.preventDefault(); }); }
})();
</script>
@endsection
