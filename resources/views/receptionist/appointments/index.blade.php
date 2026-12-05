@extends('layouts.app')
@section('title', 'Appointments')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h3 mb-0">Appointments</h1>
    <div class="d-flex gap-2"><a class="btn btn-outline-primary" href="{{ desk_route('requests.index') }}">Requests</a><a class="btn btn-outline-primary" href="{{ desk_route('queue') }}">Waiting queue</a><a class="btn btn-outline-primary" href="{{ desk_route('holidays.index') }}">Holidays</a></div></div>
<p class="text-body-secondary">Showing today by default. Use the filters for other days.</p>
@include('appointments._filters', ['action' => desk_route('appointments.index'), 'statuses' => \App\Http\Requests\Appointments\AppointmentFilterRequest::STATUSES, 'doctors' => $doctors, 'searchLabel' => 'Patient or booking ID', 'searchHint' => 'Name, patient ID, booking ID'])
@if ($appointments->isEmpty())
    <div class="text-center text-body-secondary py-5"><i class="bi bi-calendar-x fs-1" aria-hidden="true"></i><p class="mt-2">No appointments match these filters.</p></div>
@else
<div class="table-responsive"><table class="table table-hover align-middle"><caption class="visually-hidden">Appointments at this clinic</caption>
    <thead><tr><th scope="col">Date &amp; time</th><th scope="col">Patient</th><th scope="col">Doctor</th><th scope="col">Booking ID</th><th scope="col">Status</th><th scope="col" class="text-end">Actions</th></tr></thead>
    <tbody>@foreach ($appointments as $a)
        <tr><td>{{ $a->appointment_date->format('D, d M') }} <strong>{{ substr($a->appointment_time, 0, 5) }}</strong></td>
            <td>{{ $a->familyMember?->full_name ?? $a->patient->full_name }}<br><span class="small text-body-secondary">{{ $a->patient->patient_code }}</span></td>
            <td>Dr. {{ $a->doctor->full_name }}</td>
            <td><a href="{{ route('appointments.show', $a) }}">{{ $a->booking_code }}</a></td>
            <td><x-status-badge :status="$a->status" /></td>
            <td class="text-end text-nowrap">
                @foreach (array_diff(\App\Services\Appointments\BookingService::TRANSITIONS[$a->status] ?? [], ['CANCELLED']) as $next)
                    <form class="d-inline" method="POST" action="{{ desk_route('appointments.status', $a) }}" data-loading>@csrf<input type="hidden" name="status" value="{{ $next }}"><button class="btn btn-sm btn-outline-{{ $next === 'NO_SHOW' ? 'danger' : 'success' }}" type="submit">{{ $next === 'CHECKED_IN' ? 'Check in' : ucwords(strtolower(str_replace('_', ' ', $next))) }}</button></form>
                @endforeach
                @if ($a->status === 'CONFIRMED')<button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#rescheduleModal" data-action-url="{{ desk_route('appointments.reschedule', $a) }}" data-doctor-id="{{ $a->doctor_id }}" data-clinic-id="{{ $a->clinic_id }}" data-summary="{{ $a->booking_code }} for {{ $a->patient->full_name }}, currently {{ $a->appointment_date->format('d M Y') }} {{ substr($a->appointment_time, 0, 5) }}">Reschedule</button>@endif
                @if (in_array($a->status, ['CONFIRMED', 'CHECKED_IN']))<button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelModal" data-action-url="{{ desk_route('appointments.cancel', $a) }}" data-summary="{{ $a->booking_code }} for {{ $a->patient->full_name }} on {{ $a->appointment_date->format('d M Y') }} at {{ substr($a->appointment_time, 0, 5) }}">Cancel</button>@endif
            </td></tr>@endforeach</tbody></table></div>
{{ $appointments->links() }}
@endif
@include('appointments._action-modals')
@endsection
