@extends('layouts.app')
@section('title', 'Token '.$entry->tokenLabel())
@section('content')
<nav aria-label="Breadcrumb"><a href="{{ desk_route('queue') }}">&larr; OPD queue</a></nav>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 my-3">
    <h1 class="h3 mb-0">Token {{ $entry->tokenLabel() }} <x-status-badge :status="$entry->status" /></h1>
    <a class="btn btn-outline-secondary" href="{{ desk_route('opd.slip', $entry) }}" target="_blank" rel="noopener"><i class="bi bi-printer me-1" aria-hidden="true"></i>Print slip</a>
</div>
@if ($entry->appointment_id === null)<div class="alert alert-warning" role="status"><strong>Unbooked walk-in.</strong> No appointment is linked, so consultation cannot start and no invoice can be created until this is resolved.</div>@endif
<div class="row g-3">
    <div class="col-lg-6"><div class="card"><div class="card-body">
        <dl class="row mb-0 small">
            <dt class="col-sm-4">Patient</dt><dd class="col-sm-8">{{ $entry->displayName() }} @if ($entry->patient)<span class="text-body-secondary">({{ $entry->patient->patient_code }})</span>@endif</dd>
            <dt class="col-sm-4">Doctor</dt><dd class="col-sm-8">Dr. {{ $entry->doctor?->full_name }}</dd>
            <dt class="col-sm-4">Date</dt><dd class="col-sm-8">{{ $entry->queue_date->format('D, d M Y') }}</dd>
            <dt class="col-sm-4">Priority</dt><dd class="col-sm-8">{{ $entry->priorityLabel() }}@if ($entry->priority_reason) &mdash; {{ $entry->priority_reason }}@endif</dd>
            <dt class="col-sm-4">Appointment</dt><dd class="col-sm-8">@if ($entry->appointment){{ $entry->appointment->booking_code }} at {{ substr($entry->appointment->appointment_time, 0, 5) }}@else None @endif</dd>
            <dt class="col-sm-4">Visit reason</dt><dd class="col-sm-8">{{ $entry->visit_reason ?: '—' }}</dd>
            @if ($entry->late_minutes)<dt class="col-sm-4">Late by</dt><dd class="col-sm-8">{{ $entry->late_minutes }} min</dd>@endif
        </dl></div></div></div>
    <div class="col-lg-6"><div class="card"><div class="card-body">
        <h2 class="h6">Actions</h2>
        @forelse ($allowedTo as $to)
            <form class="d-inline" method="POST" action="{{ desk_route('opd.status', $entry) }}" data-loading @if (in_array($to, ['Cancelled', 'No Show'], true)) data-confirm="Mark this token as {{ $to }}?" @endif>@csrf<input type="hidden" name="status" value="{{ $to }}"><button class="btn btn-sm btn-outline-secondary" type="submit">{{ $to === 'Waiting' ? 'Re-queue' : ($to === 'Skipped' ? 'Skip' : $to) }}</button></form>
        @empty
            <p class="small text-body-secondary mb-0">No actions available in the status “{{ $entry->status }}”.</p>
        @endforelse
        @if ($entry->isActive())
        <hr>
        <form method="POST" action="{{ desk_route('opd.priority', $entry) }}" class="row g-2" data-loading>@csrf
            <div class="col-sm-5"><label class="form-label small" for="pp">Priority</label><select class="form-select form-select-sm" id="pp" name="priority">@foreach ($priorities as $k => $l)<option value="{{ $k }}" @selected($entry->priority === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="col-sm-7"><label class="form-label small" for="pr">Reason (required)</label><input class="form-control form-control-sm" id="pr" name="reason" required minlength="3" maxlength="255"></div>
            <div class="col-12"><button class="btn btn-sm btn-primary" type="submit">Change priority</button></div>
        </form>
        @endif
        @if (count($slots))
        <hr>
        <form method="POST" action="{{ desk_route('opd.resolve', $entry) }}" class="row g-2" data-loading>@csrf
            <div class="col-8"><label class="form-label small" for="rs">Book a free slot today for this patient</label><select class="form-select form-select-sm" id="rs" name="slot_time">@foreach ($slots as $s)<option value="{{ $s['start'] ?? $s }}">{{ $s['start'] ?? $s }}</option>@endforeach</select></div>
            <div class="col-4 d-flex align-items-end"><button class="btn btn-sm btn-success" type="submit">Link appointment</button></div>
        </form>
        @endif
    </div></div></div>
    <div class="col-12"><div class="card"><div class="card-header fw-semibold">History</div>
        <ul class="list-group list-group-flush small">
        @forelse ($entry->history as $h)
            <li class="list-group-item">{{ $h->created_at?->format('H:i') }} &middot; {{ ucwords(strtolower(str_replace('_', ' ', $h->event))) }}@if ($h->from_status || $h->to_status) &middot; {{ $h->from_status ?? '—' }} &rarr; {{ $h->to_status ?? '—' }}@endif @if ($h->reason) &middot; {{ $h->reason }}@endif <span class="text-body-secondary">({{ $h->actor?->role ?? 'system' }})</span></li>
        @empty
            <li class="list-group-item text-body-secondary">No history yet.</li>
        @endforelse
        </ul></div></div>
</div>
@endsection
