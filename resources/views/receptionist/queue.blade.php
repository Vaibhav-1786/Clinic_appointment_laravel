@extends('layouts.app')
@section('title', 'OPD queue')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Today's OPD queue <small class="text-body-secondary fs-6">{{ \Carbon\Carbon::parse($today)->format('D, d M Y') }}</small></h1>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-primary" href="{{ desk_route('opd.walk-in') }}"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Add walk-in</a>
        <a class="btn btn-outline-secondary" href="{{ desk_route('appointments.index') }}">All appointments</a>
    </div>
</div>
<form class="row g-2 mb-3" method="GET" action="{{ desk_route('queue') }}" role="search" aria-label="Filter the queue">
    <div class="col-md-3"><label class="form-label small mb-0" for="f-doc">Doctor</label><select class="form-select form-select-sm" id="f-doc" name="doctor_id"><option value="">All doctors</option>@foreach ($doctors as $d)<option value="{{ $d->id }}" @selected(($filters['doctor_id'] ?? '') == $d->id)>Dr. {{ $d->full_name }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label small mb-0" for="f-st">Status</label><select class="form-select form-select-sm" id="f-st" name="status"><option value="">All</option>@foreach (['Waiting','Called','In Consultation','Completed','Cancelled','No Show','Skipped'] as $s)<option @selected(($filters['status'] ?? '') === $s)>{{ $s }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label small mb-0" for="f-q">Name, token or booking code</label><input class="form-control form-control-sm" id="f-q" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"></div>
    <div class="col-md-2 d-flex align-items-end"><button class="btn btn-sm btn-outline-primary w-100" type="submit">Apply</button></div>
</form>
<p class="small text-body-secondary" role="status" aria-live="polite" data-opd-live>Refreshes automatically every {{ $pollSeconds }} seconds.</p>
<div data-opd-board data-board-url="{{ desk_route('opd.board') }}" data-board-query="{{ http_build_query(array_filter($filters)) }}" data-poll-seconds="{{ $pollSeconds }}">
    @include('receptionist.opd._board')
</div>
@endsection
