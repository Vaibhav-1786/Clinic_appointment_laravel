@extends('layouts.app')
@section('title', 'Waitlist')
@section('content')
<div class="d-flex justify-content-between align-items-center mb-3"><h1 class="h3 mb-0">My waitlist</h1><a class="btn btn-outline-primary" href="{{ route('patient.appointments.index') }}">My appointments</a></div>
<div class="row g-4">
    <div class="col-lg-5"><div class="card"><div class="card-body">
        <h2 class="h5">Join a waitlist</h2>
        <p class="text-body-secondary small">If a slot opens in your preferred window we'll notify you; you then claim it with one click.</p>
        @unless ($hasCity)
            <div class="alert alert-warning" role="status">Please complete your location (state and city) to join a waitlist at a clinic in your city. <a href="{{ route('patient.profile.edit') }}">Complete your location</a></div>
        @else
        <form method="POST" action="{{ route('patient.waitlist.store') }}" data-booking-form data-loading novalidate data-clinics-url="{{ route('appointments.clinics') }}" data-doctors-url="{{ route('appointments.doctors') }}">
            @csrf
            <div class="mb-2"><label class="form-label" for="clinic_q">Find a clinic</label><input id="clinic_q" type="search" class="form-control" autocomplete="off"></div>
            <div class="mb-3"><label class="form-label" for="clinic_id">Clinic</label><select id="clinic_id" name="clinic_id" class="form-select" data-selected="{{ old('clinic_id') }}" required><option value="">Loading...</option></select></div>
            <div class="mb-3"><label class="form-label" for="doctor_id">Doctor</label><select id="doctor_id" name="doctor_id" class="form-select" data-selected="{{ old('doctor_id') }}" required><option value="">Select a clinic first</option></select><div class="form-text text-danger" data-lookup-status role="status"></div></div>
            <x-form.input name="preferred_date" label="Preferred date" type="date" required :value="old('preferred_date')" />
            <div class="row"><div class="col-6"><x-form.input name="preferred_time_start" label="From" type="time" required /></div><div class="col-6"><x-form.input name="preferred_time_end" label="To" type="time" required /></div></div>
            @if ($family->isNotEmpty())<div class="mb-3"><label class="form-label" for="wl_family">For</label><select id="wl_family" name="family_member_id" class="form-select"><option value="">Myself</option>@foreach ($family as $f)<option value="{{ $f->id }}">{{ $f->full_name }}</option>@endforeach</select></div>@endif
            <x-form.input name="reason" label="Reason (optional)" maxlength="500" />
            @include('patient._fee-summary')
            <button class="btn btn-primary" type="submit">Join waitlist</button>
        </form>
        @endunless
    </div></div></div>
    <div class="col-lg-7">
        @if ($entries->isEmpty())
            <div class="text-center text-body-secondary py-5"><i class="bi bi-hourglass fs-1" aria-hidden="true"></i><p class="mt-2">You're not on any waitlist.</p></div>
        @else
            <div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Your waitlist entries</caption>
                <thead><tr><th scope="col">Doctor / clinic</th><th scope="col">Preferred</th><th scope="col">Status</th><th scope="col" class="text-end">Actions</th></tr></thead>
                <tbody>@foreach ($entries as $e)
                    <tr><td>Dr. {{ $e->doctor->full_name }}<br><span class="text-body-secondary small">{{ $e->clinic->name }}</span></td>
                        <td>{{ $e->preferred_date->format('D, d M Y') }}<br><span class="text-body-secondary small">{{ substr($e->preferred_time_start, 0, 5) }}-{{ substr($e->preferred_time_end, 0, 5) }}</span></td>
                        <td><x-status-badge :status="$e->status" /></td>
                        <td class="text-end text-nowrap">
                            @if ($e->status === 'NOTIFIED')<form class="d-inline" method="POST" action="{{ route('patient.waitlist.claim', $e) }}" data-loading>@csrf<button class="btn btn-sm btn-success" type="submit">Claim slot</button></form>@endif
                            @if (in_array($e->status, ['WAITING', 'NOTIFIED']))<form class="d-inline" method="POST" action="{{ route('patient.waitlist.cancel', $e) }}" data-confirm="Leave this waitlist?">@csrf<button class="btn btn-sm btn-outline-danger" type="submit">Leave</button></form>@endif
                        </td></tr>
                @endforeach</tbody></table></div>
            {{ $entries->links() }}
        @endif
    </div>
</div>
@endsection
