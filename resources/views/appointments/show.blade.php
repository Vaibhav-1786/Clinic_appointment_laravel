@extends('layouts.app')
@section('title', 'Appointment '.($a->booking_code ?? '#'.$a->id))
@section('content')
@php($role = auth()->user()->role)
<nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ route($role === 'patient' ? 'patient.appointments.index' : $role.'.appointments.index') }}">Appointments</a></li><li class="breadcrumb-item active" aria-current="page">{{ $a->booking_code ?? '#'.$a->id }}</li></ol></nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div><h1 class="h3 mb-1">Appointment {{ $a->booking_code }}</h1><x-status-badge :status="$a->status" /></div>
    @if ($a->consultation_mode === 'ONLINE' && in_array($role, ['patient', 'doctor'], true) && in_array($a->status, \App\Services\Video\VideoCallService::OPEN_STATUSES, true))
        <a class="btn btn-primary" href="{{ route('video.room', $a) }}"><i class="bi bi-camera-video me-1" aria-hidden="true"></i>{{ __('video.join_link') }}</a>
    @endif
    <a class="btn btn-outline-secondary" href="{{ route('appointments.slip', $a) }}" target="_blank" rel="noopener"><i class="bi bi-printer me-1" aria-hidden="true"></i>Print slip</a>
</div>
<div class="row g-4">
    <div class="col-lg-7"><div class="card"><div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-4">Date</dt><dd class="col-sm-8">{{ $a->appointment_date->format('l, d F Y') }}</dd>
            <dt class="col-sm-4">Time</dt><dd class="col-sm-8">{{ substr($a->appointment_time, 0, 5) }}@if($a->end_time) &ndash; {{ substr($a->end_time, 0, 5) }}@endif</dd>
            <dt class="col-sm-4">Doctor</dt><dd class="col-sm-8">Dr. {{ $a->doctor->full_name }} <span class="text-body-secondary">{{ $a->doctor->specialization }}</span></dd>
            <dt class="col-sm-4">Clinic</dt><dd class="col-sm-8">{{ $a->clinic->name }}</dd>
            @if ($role === 'patient')<dt class="col-sm-4">Consultation fee</dt><dd class="col-sm-8">{{ \App\Services\Clinics\DoctorFeeService::label(app(\App\Services\Clinics\DoctorFeeService::class)->feeAtClinic((int) $a->doctor_id, (int) $a->clinic_id)) }} <span class="text-body-secondary">(Dr. {{ $a->doctor->full_name }} at {{ $a->clinic->name }}, currently listed fee)</span><br><span class="small text-body-secondary">{{ \App\Services\Clinics\DoctorFeeService::DISCLAIMER }}</span></dd>@endif
            <dt class="col-sm-4">Patient</dt><dd class="col-sm-8">{{ $a->familyMember?->full_name ?? $a->patient->full_name }}@if($a->familyMember) <span class="text-body-secondary">(booked by {{ $a->patient->full_name }})</span>@endif
                @if ($role !== 'patient')<a class="ms-2 small" href="{{ route('patients.show', $a->patient_id) }}">patient record</a>@endif</dd>
            <dt class="col-sm-4">Visit type</dt><dd class="col-sm-8">{{ $a->consultation_mode === 'ONLINE' ? 'Online' : 'In person' }}</dd>
            @if ($a->reason)<dt class="col-sm-4">Reason</dt><dd class="col-sm-8">{{ $a->reason }}</dd>@endif
            @if ($a->cancellation_reason)<dt class="col-sm-4">Cancellation reason</dt><dd class="col-sm-8">{{ $a->cancellation_reason }}</dd>@endif
        </dl>
    </div></div>
    <div class="mt-3 d-flex flex-wrap gap-2">
        @php($billInv = in_array($role, ['patient', 'doctor', 'receptionist'], true) ? \App\Models\Invoice::query()->where('appointment_id', $a->id)->where('status', '!=', 'VOID')->first() : null)
        @if ($billInv) @can('view', $billInv)<a class="btn btn-outline-primary" href="{{ route('invoices.show', $billInv) }}"><i class="bi bi-receipt me-1" aria-hidden="true"></i>Invoice {{ $billInv->invoice_number }}</a>@endcan @endif
        @if ($role === 'doctor') @can('clinical', $a)<a class="btn btn-primary" href="{{ route('doctor.consultation.show', $a) }}"><i class="bi bi-clipboard2-pulse me-1" aria-hidden="true"></i>Open consultation</a>@endcan @endif
        @if ($role === 'patient' && $a->status === 'CONFIRMED' && $a->appointment_date->gte(now()->startOfDay()))<form method="POST" action="{{ route('patient.appointments.acknowledge', $a) }}" data-loading>@csrf<button class="btn btn-outline-success" type="submit"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Confirm attendance</button></form>@endif
        @if ($role === 'patient') @foreach ($a->prescriptions->where('status', '!=', 'draft') as $rx)<a class="btn btn-outline-primary" href="{{ route('prescriptions.show', $rx) }}"><i class="bi bi-capsule me-1" aria-hidden="true"></i>Prescription #{{ $rx->id }}</a>@endforeach @endif
        @can('reschedule', $a) @if ($a->status === 'CONFIRMED')
            <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#rescheduleModal" data-action-url="{{ route($role.'.appointments.reschedule', $a) }}" data-doctor-id="{{ $a->doctor_id }}" data-clinic-id="{{ $a->clinic_id }}" data-summary="Currently {{ $a->appointment_date->format('d M Y') }} at {{ substr($a->appointment_time, 0, 5) }}">Reschedule</button>
        @endif @endcan
        @can('changeStatus', $a)
            @foreach ((\App\Services\Appointments\BookingService::TRANSITIONS[$a->status] ?? []) as $next)
                @continue($next === 'CANCELLED')
                <form method="POST" action="{{ route($role.'.appointments.status', $a) }}" data-loading>@csrf<input type="hidden" name="status" value="{{ $next }}"><button class="btn btn-outline-{{ $next === 'NO_SHOW' ? 'danger' : 'success' }}" type="submit">Mark {{ strtolower(str_replace('_', ' ', $next)) }}</button></form>
            @endforeach
        @endcan
        @can('cancel', $a) @if (in_array($a->status, $role === 'patient' ? ['CONFIRMED'] : ['CONFIRMED', 'CHECKED_IN'], true))
            <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelModal" data-action-url="{{ $role === 'doctor' ? route('doctor.appointments.status', $a) : route($role.'.appointments.cancel', $a) }}" data-summary="{{ $a->booking_code }} on {{ $a->appointment_date->format('d M Y') }} at {{ substr($a->appointment_time, 0, 5) }}">Cancel appointment</button>
        @endif @endcan
    </div></div>
    <div class="col-lg-5"><div class="card"><div class="card-body">
        <h2 class="h5">History</h2>
        <ol class="list-unstyled mb-0">
        @forelse ($a->statusHistory as $h)
            <li class="border-start border-2 ps-3 pb-3">
                <div class="fw-semibold">@switch($h->event)
                    @case('BOOKED') Booked @break
                    @case('RESCHEDULED') Rescheduled @break
                    @case('CANCELLED') Cancelled @break
                    @case('REMINDER_SENT') Reminder sent @break
                    @default {{ ucwords(strtolower(str_replace('_', ' ', (string) $h->from_status))) }} &rarr; {{ ucwords(strtolower(str_replace('_', ' ', (string) $h->to_status))) }}
                @endswitch</div>
                @if ($h->event === 'RESCHEDULED')<div class="small">{{ $h->old_date?->format('d M') }} {{ substr((string) $h->old_time, 0, 5) }} &rarr; {{ $h->new_date?->format('d M') }} {{ substr((string) $h->new_time, 0, 5) }}</div>@endif
                @if ($h->note)<div class="small text-body-secondary">{{ $h->note }}</div>@endif
                <div class="small text-body-secondary">{{ $h->created_at->timezone(\App\Services\Appointments\ClinicTime::zone())->format('d M Y H:i') }} @if($h->actor_role)&middot; {{ ucfirst($h->actor_role) }}@endif</div>
            </li>
        @empty
            <li class="text-body-secondary">No history recorded (this appointment was created before history tracking).</li>
        @endforelse
        </ol>
    </div></div></div>
</div>
@if ($role === 'receptionist') @can('recordVitals', $a) @if (\App\Services\Clinical\ClinicalRules::vitalsOpen($a))
<section class="card mt-4" aria-labelledby="h-fd"><div class="card-body"><h2 class="h5" id="h-fd"><i class="bi bi-heart-pulse me-1 text-brand" aria-hidden="true"></i>Record vitals (front desk)</h2>
    @include('clinical._vitals-form', ['action' => route('receptionist.vitals.store', $a), 'idp' => 'rv'])
    <p class="small text-body-secondary mt-2 mb-0">The treating doctor sees these readings in the consultation.</p></div></section>
@endif @endcan @endif
@include('appointments._action-modals')
@if (auth()->user()?->role === 'receptionist')<p class="mt-3 d-print-none"><a href="{{ route('receptionist.checklist.show', $a) }}">Front-desk checklist</a></p>@endif
@endsection
