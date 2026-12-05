@extends('layouts.app')
@section('title', 'Appointment requests')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h3 mb-0">Appointment requests</h1>
    <div class="d-flex gap-2"><a class="btn btn-outline-primary" href="{{ desk_route('appointments.index') }}">Appointments</a><a class="btn btn-outline-primary" href="{{ desk_route('waitlist.index') }}">Waitlist</a></div></div>
@include('appointments._filters', ['action' => desk_route('requests.index'), 'statuses' => \App\Http\Requests\Appointments\AppointmentFilterRequest::REQUEST_STATUSES, 'doctors' => $doctors, 'searchLabel' => 'Patient', 'searchHint' => 'Name or patient ID'])
@if ($requests->isEmpty())
    <div class="text-center text-body-secondary py-5"><i class="bi bi-inbox fs-1" aria-hidden="true"></i><p class="mt-2">Nothing waiting. New patient requests appear here.</p></div>
@else
<div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Appointment requests for this clinic</caption>
    <thead><tr><th scope="col">Requested for</th><th scope="col">Patient</th><th scope="col">Doctor</th><th scope="col">Reason</th><th scope="col">Status</th><th scope="col" class="text-end">Actions</th></tr></thead>
    <tbody>@foreach ($requests as $r)
        <tr>
            <td>{{ $r->requested_date->format('D, d M Y') }}<br><strong>{{ substr($r->requested_time, 0, 5) }}</strong></td>
            <td><a href="{{ route('patients.show', $r->patient_id) }}">{{ $r->familyMember?->full_name ?? $r->patient->full_name }}</a><br><span class="small text-body-secondary">{{ $r->patient->patient_code }}</span></td>
            <td>Dr. {{ $r->doctor->full_name }}</td>
            <td class="small">{{ \Illuminate\Support\Str::limit($r->reason, 60) }}</td>
            <td><x-status-badge :status="$r->status" /></td>
            <td class="text-end text-nowrap">
                @if (in_array($r->status, ['PENDING', 'UNDER_REVIEW', 'RESCHEDULED']))
                    <form class="d-inline" method="POST" action="{{ desk_route('requests.approve', $r) }}" data-loading>@csrf<button class="btn btn-sm btn-success" type="submit">Approve</button></form>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#rescheduleModal" data-action-url="{{ desk_route('requests.reschedule', $r) }}" data-doctor-id="{{ $r->doctor_id }}" data-clinic-id="{{ $r->clinic_id }}" data-summary="Request for Dr. {{ $r->doctor->full_name }}, currently {{ $r->requested_date->format('d M Y') }} {{ substr($r->requested_time, 0, 5) }}">Reschedule</button>
                    @if (in_array($r->status, ['PENDING', 'UNDER_REVIEW']))<button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rejectModal" data-action-url="{{ desk_route('requests.reject', $r) }}">Reject</button>@endif
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#cancelModal" data-action-url="{{ desk_route('requests.cancel', $r) }}" data-summary="Request from {{ $r->patient->full_name }} on {{ $r->requested_date->format('d M Y') }}">Cancel</button>
                @elseif ($r->status === 'APPROVED')
                    <span class="text-body-secondary small">Approved</span>
                @endif
            </td>
        </tr>@endforeach</tbody></table></div>
{{ $requests->links() }}
@endif

<div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" method="POST" action="#" data-reject-form data-loading>@csrf
    <div class="modal-header"><h2 class="modal-title fs-5" id="rejectModalLabel">Reject this request?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body"><label for="reject_reason" class="form-label">Reason shown to the patient</label><input id="reject_reason" name="reason" class="form-control" maxlength="255"></div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Back</button><button type="submit" class="btn btn-danger">Reject request</button></div></form></div></div>
@include('appointments._action-modals', ['noun' => 'request'])
@push('scripts')<script nonce="{{ $cspNonce ?? '' }}">document.getElementById('rejectModal').addEventListener('show.bs.modal', function (e) { this.querySelector('[data-reject-form]').action = e.relatedTarget.dataset.actionUrl; });</script>@endpush
@endsection
