@extends('layouts.app')
@section('title', 'Waitlist')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h3 mb-0">Waitlist</h1>
    <form method="GET" class="d-flex gap-2 align-items-center"><label class="visually-hidden" for="wl_status">Status</label>
        <select id="wl_status" name="status" class="form-select"><option value="">Active (waiting / notified)</option>@foreach (['WAITING', 'NOTIFIED', 'BOOKED', 'CANCELLED', 'EXPIRED'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ ucfirst(strtolower($s)) }}</option>@endforeach</select><button class="btn btn-outline-primary" type="submit">Filter</button></form></div>
@if ($entries->isEmpty())
    <div class="text-center text-body-secondary py-5"><i class="bi bi-hourglass fs-1" aria-hidden="true"></i><p class="mt-2">No waitlist entries.</p></div>
@else
<div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Waitlist entries for this clinic</caption>
    <thead><tr><th scope="col">Patient</th><th scope="col">Doctor</th><th scope="col">Preferred</th><th scope="col">Status</th><th scope="col" class="text-end">Action</th></tr></thead>
    <tbody>@foreach ($entries as $e)<tr>
        <td>{{ $e->patient->full_name }}<br><span class="small text-body-secondary">{{ $e->patient->patient_code }}</span></td><td>Dr. {{ $e->doctor->full_name }}</td>
        <td>{{ $e->preferred_date->format('D, d M Y') }}<br><span class="small text-body-secondary">{{ substr($e->preferred_time_start, 0, 5) }}&ndash;{{ substr($e->preferred_time_end, 0, 5) }}</span></td>
        <td><x-status-badge :status="$e->status" /></td>
        <td class="text-end">@if ($e->status === 'WAITING')<form method="POST" action="{{ desk_route('waitlist.notify', $e) }}" data-confirm="Tell this patient a slot is available now?">@csrf<button class="btn btn-sm btn-outline-primary" type="submit">Notify</button></form>@endif</td></tr>@endforeach</tbody></table></div>
{{ $entries->links() }}
@endif
@endsection
