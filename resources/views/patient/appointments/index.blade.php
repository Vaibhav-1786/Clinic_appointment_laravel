@extends('layouts.app')
@section('title', 'My appointments')
@section('content')
@php($statuses = \App\Http\Requests\Appointments\AppointmentFilterRequest::STATUSES)
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">My appointments</h1>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-primary" href="{{ route('patient.waitlist.index') }}"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>Waitlist</a>
        <a class="btn btn-primary" href="{{ route('patient.appointments.create') }}"><i class="bi bi-calendar-plus me-1" aria-hidden="true"></i>Book an appointment</a>
    </div>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item"><a class="nav-link {{ $tab === 'appointments' ? 'active' : '' }}" href="{{ route('patient.appointments.index', ['tab' => 'appointments']) }}" @if($tab === 'appointments') aria-current="page" @endif>Appointments <span class="badge text-bg-secondary">{{ $appointments->total() }}</span></a></li>
    <li class="nav-item"><a class="nav-link {{ $tab === 'requests' ? 'active' : '' }}" href="{{ route('patient.appointments.index', ['tab' => 'requests']) }}" @if($tab === 'requests') aria-current="page" @endif>Requests <span class="badge text-bg-secondary">{{ $requests->total() }}</span></a></li>
</ul>

@if ($tab === 'appointments')
    @include('appointments._filters', ['action' => route('patient.appointments.index'), 'statuses' => $statuses, 'searchLabel' => 'Doctor', 'searchHint' => 'Doctor name'])
    @if ($appointments->isEmpty())
        <div class="text-center text-body-secondary py-5"><i class="bi bi-calendar-x fs-1" aria-hidden="true"></i><p class="mt-2 mb-3">No appointments found.</p><a class="btn btn-primary" href="{{ route('patient.appointments.create') }}">Book your first appointment</a></div>
    @else
        <div class="table-responsive"><table class="table table-hover align-middle">
            <caption class="visually-hidden">Your appointments</caption>
            <thead><tr><th scope="col">Booking ID</th><th scope="col">Date &amp; time</th><th scope="col">Doctor</th><th scope="col">Clinic</th><th scope="col">Status</th><th scope="col" class="text-end">Actions</th></tr></thead>
            <tbody>
            @foreach ($appointments as $a)
                <tr>
                    <td><a href="{{ route('appointments.show', $a) }}" class="fw-semibold">{{ $a->booking_code ?? '#'.$a->id }}</a></td>
                    <td>{{ $a->appointment_date->format('D, d M Y') }}<br><span class="text-body-secondary">{{ substr($a->appointment_time, 0, 5) }}</span></td>
                    <td>Dr. {{ $a->doctor->full_name }}<br><span class="text-body-secondary small">{{ $a->doctor->specialization }}</span></td>
                    <td>{{ $a->clinic->name }}</td>
                    <td><x-status-badge :status="$a->status" /></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('appointments.slip', $a) }}" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i><span class="visually-hidden">Print slip for {{ $a->booking_code }}</span></a>
                        @if ($a->status === 'CONFIRMED')
                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#rescheduleModal"
                                data-action-url="{{ route('patient.appointments.reschedule', $a) }}" data-doctor-id="{{ $a->doctor_id }}" data-clinic-id="{{ $a->clinic_id }}"
                                data-summary="{{ $a->booking_code }} with Dr. {{ $a->doctor->full_name }}, currently {{ $a->appointment_date->format('d M Y') }} {{ substr($a->appointment_time, 0, 5) }}">Reschedule</button>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelModal"
                                data-action-url="{{ route('patient.appointments.cancel', $a) }}" data-summary="{{ $a->booking_code }} with Dr. {{ $a->doctor->full_name }} on {{ $a->appointment_date->format('d M Y') }} at {{ substr($a->appointment_time, 0, 5) }}">Cancel</button>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        {{ $appointments->links() }}
    @endif
@else
    <p class="text-body-secondary">Requests are confirmed by the clinic. An approved request becomes an appointment.</p>
    @if ($requests->isEmpty())
        <div class="text-center text-body-secondary py-5"><i class="bi bi-inbox fs-1" aria-hidden="true"></i><p class="mt-2">No requests yet.</p></div>
    @else
        <div class="table-responsive"><table class="table align-middle">
            <caption class="visually-hidden">Your appointment requests</caption>
            <thead><tr><th scope="col">Requested for</th><th scope="col">Doctor</th><th scope="col">Clinic</th><th scope="col">Status</th><th scope="col">Note from clinic</th><th scope="col" class="text-end">Actions</th></tr></thead>
            <tbody>
            @foreach ($requests as $r)
                <tr>
                    <td>{{ $r->requested_date->format('D, d M Y') }}<br><span class="text-body-secondary">{{ substr($r->requested_time, 0, 5) }}</span></td>
                    <td>Dr. {{ $r->doctor->full_name }}</td><td>{{ $r->clinic->name }}</td>
                    <td><x-status-badge :status="$r->status" /></td>
                    <td>{{ $r->decision_note }}</td>
                    <td class="text-end">
                        @if (in_array($r->status, ['PENDING', 'UNDER_REVIEW', 'RESCHEDULED']))
                            <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelModal"
                                data-action-url="{{ route('patient.requests.cancel', $r) }}" data-summary="Request for Dr. {{ $r->doctor->full_name }} on {{ $r->requested_date->format('d M Y') }} at {{ substr($r->requested_time, 0, 5) }}">Cancel request</button>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        {{ $requests->links() }}
    @endif
@endif
@include('appointments._action-modals', ['noun' => 'booking'])
@endsection
