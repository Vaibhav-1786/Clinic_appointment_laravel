@extends('layouts.app')
@section('title', 'My appointments')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h3 mb-0">Appointments</h1><a class="btn btn-outline-primary" href="{{ route('doctor.schedule.show') }}"><i class="bi bi-calendar-week me-1" aria-hidden="true"></i>My schedule</a></div>
@include('appointments._filters', ['action' => route('doctor.appointments.index'), 'statuses' => \App\Http\Requests\Appointments\AppointmentFilterRequest::STATUSES, 'searchLabel' => 'Patient or booking ID', 'searchHint' => 'Name, patient ID or booking ID'])
@if ($appointments->isEmpty())
    <div class="text-center text-body-secondary py-5"><i class="bi bi-calendar-check fs-1" aria-hidden="true"></i><p class="mt-2">No appointments match. Upcoming appointments appear here once patients are confirmed.</p></div>
@else
<div class="table-responsive"><table class="table table-hover align-middle"><caption class="visually-hidden">Your appointments at this clinic</caption>
    <thead><tr><th scope="col">Date &amp; time</th><th scope="col">Patient</th><th scope="col">Booking ID</th><th scope="col">Status</th><th scope="col" class="text-end">Next step</th></tr></thead>
    <tbody>@foreach ($appointments as $a)
        <tr class="{{ $a->appointment_date->toDateString() === $today ? 'table-active' : '' }}">
            <td>{{ $a->appointment_date->format('D, d M') }} <strong>{{ substr($a->appointment_time, 0, 5) }}</strong></td>
            <td>{{ $a->familyMember?->full_name ?? $a->patient->full_name }}<br><span class="small text-body-secondary">{{ $a->patient->patient_code }}</span></td>
            <td><a href="{{ route('appointments.show', $a) }}">{{ $a->booking_code }}</a></td>
            <td><x-status-badge :status="$a->status" /></td>
            <td class="text-end text-nowrap">
                @if (in_array($a->status, ['CONFIRMED', 'CHECKED_IN', 'IN_CONSULTATION', 'COMPLETED'], true))<a class="btn btn-sm btn-primary me-1" href="{{ route('doctor.consultation.show', $a) }}"><i class="bi bi-clipboard2-pulse me-1" aria-hidden="true"></i>{{ in_array($a->status, ['CHECKED_IN', 'IN_CONSULTATION'], true) ? 'Consult' : 'Record' }}</a>@endif
                @foreach (array_diff(\App\Services\Appointments\BookingService::TRANSITIONS[$a->status] ?? [], ['CANCELLED']) as $next)
                    <form class="d-inline" method="POST" action="{{ route('doctor.appointments.status', $a) }}" data-loading>@csrf<input type="hidden" name="status" value="{{ $next }}">
                        <button class="btn btn-sm btn-outline-{{ $next === 'NO_SHOW' ? 'danger' : 'success' }}" type="submit">{{ ucwords(strtolower(str_replace('_', ' ', $next))) }}</button></form>
                @endforeach
            </td>
        </tr>@endforeach</tbody></table></div>
{{ $appointments->links() }}
@endif
@endsection
