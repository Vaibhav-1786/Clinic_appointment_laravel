@extends('layouts.app')
@section('title', 'Health timeline')
@section('content')
<h1 class="h3">Health timeline</h1>
<p class="text-body-secondary">{{ $member ? 'Showing: '.$member->full_name : 'Showing: you (the account holder)' }}. Records appear only when they are linked to a visit for this person.</p>
<form method="GET" class="card card-body mb-3"><div class="row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label" for="member">Person</label><select id="member" name="member" class="form-select"><option value="">Me</option>@foreach ($family as $f)<option value="{{ $f->id }}" @selected($member?->id === $f->id)>{{ $f->full_name }}</option>@endforeach</select></div>
    <div class="col-6 col-md-2"><label class="form-label" for="from">From</label><input id="from" type="date" name="from" class="form-control" value="{{ $filters['from'] ?? '' }}"></div>
    <div class="col-6 col-md-2"><label class="form-label" for="to">To</label><input id="to" type="date" name="to" class="form-control" value="{{ $filters['to'] ?? '' }}"></div>
    <div class="col-md-4"><span class="form-label d-block">Record types</span>@foreach ($types as $k => $label)<div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="types[]" value="{{ $k }}" id="t_{{ $k }}" @checked(in_array($k, $filters['types'] ?? []))><label class="form-check-label small" for="t_{{ $k }}">{{ $label }}</label></div>@endforeach</div>
    <div class="col-md-1"><button class="btn btn-primary w-100" type="submit">Filter</button></div></div></form>
@if ($hidden > 0)<div class="alert alert-warning small" role="note">{{ $hidden }} reading(s) you entered yourself are not shown, because they cannot be reliably linked to one person.</div>@endif
@if ($events->isEmpty())<div class="text-center text-body-secondary py-5"><i class="bi bi-clock-history fs-1" aria-hidden="true"></i><p class="mt-2">No records to show for these filters.</p></div>
@else
<ol class="list-unstyled">@foreach ($events as $e)
    <li class="card mb-2"><div class="card-body py-2"><div class="d-flex justify-content-between flex-wrap"><strong>{{ $e['title'] }}</strong><span class="small text-body-secondary">{{ \Carbon\Carbon::parse($e['at'])->format('d M Y') }}</span></div>@if ($e['detail'])<div class="small">{{ $e['detail'] }}</div>@endif<span class="badge text-bg-light border">{{ $types[$e['type']] }}</span></div></li>
@endforeach</ol>{{ $events->links() }}@endif
<p class="small text-body-secondary">Consultation notes are not shown here. Your doctor's notes are not available to patients yet.</p>
@endsection
