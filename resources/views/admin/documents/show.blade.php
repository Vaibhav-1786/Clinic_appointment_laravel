@extends('layouts.app')
@section('title', 'Document #'.$document->id)
@section('content')
<h1 class="h3">Document #{{ $document->id }} — {{ $document->doc_type }}</h1>
<p><x-status-badge :status="$document->status" /></p>

@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<dl class="row small">
    <dt class="col-sm-3">Original filename</dt><dd class="col-sm-9">{{ $document->original_name }}</dd>
    <dt class="col-sm-3">Uploaded</dt><dd class="col-sm-9">{{ $document->uploaded_at?->format('Y-m-d H:i') }}</dd>
    <dt class="col-sm-3">Issue date</dt><dd class="col-sm-9">{{ $document->issue_date?->format('Y-m-d') ?? '—' }}</dd>
    <dt class="col-sm-3">Expiry date</dt><dd class="col-sm-9">{{ $document->expiry_date?->format('Y-m-d') ?? '—' }}</dd>
    <dt class="col-sm-3">Verified by</dt><dd class="col-sm-9">{{ $document->verifier?->email ?? '—' }} @if($document->verified_at) ({{ $document->verified_at->format('Y-m-d H:i') }}) @endif</dd>
    @if ($document->rejection_reason)
    <dt class="col-sm-3">Rejection reason</dt><dd class="col-sm-9">{{ $document->rejection_reason }}</dd>
    @endif
</dl>

<a class="btn btn-sm btn-outline-secondary mb-3" href="{{ route('admin.documents.download', $document) }}">Download (private, authorized access only)</a>

@if ($document->status === 'PENDING')
<div class="d-flex gap-2">
    <form method="POST" action="{{ route('admin.documents.verify', $document) }}">@csrf<button class="btn btn-sm btn-success" type="submit">Verify</button></form>
    <form method="POST" action="{{ route('admin.documents.reject', $document) }}" class="row g-2" onsubmit="return confirm('Reject this document?');">
        @csrf
        <div class="col-auto"><input class="form-control form-control-sm" type="text" name="reason" placeholder="Rejection reason" required></div>
        <div class="col-auto"><button class="btn btn-sm btn-outline-danger" type="submit">Reject</button></div>
    </form>
</div>
@endif
@endsection
