@extends('layouts.app')
@section('title', 'Clinic holidays')
@section('content')
<h1 class="h3 mb-3">Clinic holidays</h1>
<p class="text-body-secondary">On these days no doctor at this clinic can be booked. Existing appointments are not changed - reschedule or cancel them yourself.</p>
<div class="row g-4"><div class="col-lg-5"><div class="card"><div class="card-body"><h2 class="h5">Add a holiday</h2>
    <form method="POST" action="{{ desk_route('holidays.store') }}" data-loading novalidate>@csrf
        <x-form.input name="holiday_date" label="Date" type="date" required />
        <x-form.input name="reason" label="Reason (optional)" maxlength="255" />
        <button class="btn btn-primary" type="submit">Add holiday</button></form></div></div></div>
<div class="col-lg-7">@if ($holidays->isEmpty())<div class="text-body-secondary py-4">No upcoming holidays.</div>@else
    <ul class="list-group">@foreach ($holidays as $h)<li class="list-group-item d-flex justify-content-between align-items-center"><span><strong>{{ $h->holiday_date->format('D, d M Y') }}</strong> <span class="text-body-secondary">{{ $h->reason }}</span></span>
        <form method="POST" action="{{ desk_route('holidays.destroy', $h) }}" data-confirm="Remove this holiday?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Remove</button></form></li>@endforeach</ul>@endif</div></div>
@endsection
