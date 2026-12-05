@extends('layouts.app')
@section('title', 'My schedule')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h3 mb-0">My schedule</h1><a class="btn btn-outline-primary" href="{{ route('doctor.appointments.index') }}">Appointments</a></div>
<p class="text-body-secondary">Patients can book only inside your working hours, outside breaks, and never on leave or clinic holidays. Existing appointments are never changed by editing the schedule.</p>
<div class="row g-4">
<div class="col-lg-7">
    <div class="card mb-4"><div class="card-body">
        <h2 class="h5">Weekly working hours</h2>
        @forelse ($clinics as $clinic)
            <h3 class="h6 mt-3">{{ $clinic->name }} @if($clinic->id === $currentClinicId)<span class="badge text-bg-primary">current</span>@endif</h3>
            @php($cw = $windows->where('clinic_id', $clinic->id)) @php($cb = $breaks->where('clinic_id', $clinic->id))
            @if ($cw->isEmpty())<p class="text-body-secondary small">No working hours yet - patients cannot book you here.</p>@else
            <ul class="list-group mb-2">
                @foreach ($cw as $w)<li class="list-group-item d-flex justify-content-between align-items-center"><span><strong>{{ $days[$w->day_of_week] }}</strong> {{ substr($w->start_time, 0, 5) }}&ndash;{{ substr($w->end_time, 0, 5) }}</span>
                    <form method="POST" action="{{ route('doctor.schedule.windows.destroy', $w) }}" data-confirm="Remove these working hours? Existing appointments stay.">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit"><span class="visually-hidden">Remove {{ $days[$w->day_of_week] }} hours</span><i class="bi bi-trash" aria-hidden="true"></i></button></form></li>
                    @foreach ($cb->where('day_of_week', $w->day_of_week) as $b)<li class="list-group-item d-flex justify-content-between align-items-center ps-5 small text-body-secondary"><span><i class="bi bi-cup-hot me-1" aria-hidden="true"></i>Break {{ substr($b->start_time, 0, 5) }}&ndash;{{ substr($b->end_time, 0, 5) }} {{ $b->label }}</span>
                        <form method="POST" action="{{ route('doctor.schedule.breaks.destroy', $b) }}" data-confirm="Remove this break?">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger" type="submit">Remove</button></form></li>@endforeach
                @endforeach
            </ul>@endif
        @empty
            <p class="text-body-secondary">You are not an active member of any clinic.</p>
        @endforelse
    </div></div>

    <div class="card"><div class="card-body">
        <h2 class="h5">Leave</h2>
        @if ($leaves->isEmpty())<p class="text-body-secondary">No upcoming leave.</p>@else
        <ul class="list-group mb-3">@foreach ($leaves as $l)<li class="list-group-item d-flex justify-content-between align-items-center"><span>{{ $l->leave_date->format('D, d M Y') }} <span class="text-body-secondary">{{ $l->reason }}</span></span>
            <form method="POST" action="{{ route('doctor.schedule.leaves.destroy', $l) }}" data-confirm="Remove this leave day?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Remove</button></form></li>@endforeach</ul>@endif
        <form method="POST" action="{{ route('doctor.schedule.leaves.store') }}" data-loading novalidate>@csrf
            <div class="row g-2"><div class="col-6"><x-form.input name="from_date" label="First day" type="date" required id="lv_from" bag="leave" /></div><div class="col-6"><x-form.input name="to_date" label="Last day" type="date" required id="lv_to" bag="leave" /></div></div>
            <x-form.input name="reason" label="Reason (optional)" maxlength="255" id="lv_reason" bag="leave" />
            <button class="btn btn-primary" type="submit">Add leave</button></form>
    </div></div>
</div>
<div class="col-lg-5">
    <div class="card mb-4"><div class="card-body">
        <h2 class="h5">Slot length</h2>
        <form method="POST" action="{{ route('doctor.schedule.duration') }}" class="d-flex gap-2 align-items-end" data-loading>@csrf @method('PUT')
            <div class="flex-grow-1"><label class="form-label" for="duration">Minutes per appointment</label>
                <select id="duration" name="duration" class="form-select">@foreach ($durations as $d)<option value="{{ $d }}" @selected((int) $doctor->appointment_duration_minutes === $d || (! $doctor->appointment_duration_minutes && $d === 15))>{{ $d }}</option>@endforeach</select></div>
            <button class="btn btn-primary" type="submit">Save</button></form>
    </div></div>
    <div class="card mb-4"><div class="card-body">
        <h2 class="h5">Add working hours</h2>
        <form method="POST" action="{{ route('doctor.schedule.windows.store') }}" data-loading novalidate>@csrf
            <div class="mb-3"><label class="form-label" for="w_clinic">Clinic</label><select id="w_clinic" name="clinic_id" class="form-select">@foreach ($clinics as $c)<option value="{{ $c->id }}" @selected($c->id === $currentClinicId)>{{ $c->name }}</option>@endforeach</select></div>
            <div class="mb-3"><label class="form-label" for="w_day">Day</label><select id="w_day" name="day_of_week" class="form-select">@foreach ($days as $i => $d)<option value="{{ $i }}" @selected(old('day_of_week') == $i)>{{ $d }}</option>@endforeach</select></div>
            <div class="row"><div class="col-6"><x-form.input name="start_time" label="From" type="time" required id="w_from" bag="window" /></div><div class="col-6"><x-form.input name="end_time" label="To" type="time" required id="w_to" bag="window" /></div></div>
            <p class="form-text">Add two windows on one day for a split shift (e.g. 09:00-13:00 and 16:00-19:00).</p>
            <button class="btn btn-primary" type="submit">Add hours</button></form>
    </div></div>
    <div class="card"><div class="card-body">
        <h2 class="h5">Add a break</h2>
        <form method="POST" action="{{ route('doctor.schedule.breaks.store') }}" data-loading novalidate>@csrf
            <div class="mb-3"><label class="form-label" for="b_clinic">Clinic</label><select id="b_clinic" name="clinic_id" class="form-select">@foreach ($clinics as $c)<option value="{{ $c->id }}" @selected($c->id === $currentClinicId)>{{ $c->name }}</option>@endforeach</select></div>
            <div class="mb-3"><label class="form-label" for="b_day">Day</label><select id="b_day" name="day_of_week" class="form-select">@foreach ($days as $i => $d)<option value="{{ $i }}">{{ $d }}</option>@endforeach</select></div>
            <div class="row"><div class="col-6"><x-form.input name="start_time" label="From" type="time" required id="b_from" bag="break" /></div><div class="col-6"><x-form.input name="end_time" label="To" type="time" required id="b_to" bag="break" /></div></div>
            <x-form.input name="label" label="Label (optional)" maxlength="100" id="b_label" bag="break" />
            <button class="btn btn-outline-primary" type="submit">Add break</button></form>
    </div></div>
</div>
</div>
@endsection
